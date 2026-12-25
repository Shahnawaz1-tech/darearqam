<?php

namespace App\Services\Academics;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * How much each teacher has to do in the current session, counted from the
 * roles that are open now, and who has which role in a class.
 *
 * @phpstan-type Holder array{id: int, name: string}|null
 */
class TeacherWorkload
{
    public function __construct(private readonly TeacherAssignments $teachers, private readonly TenantContext $context, private readonly AcademicOptions $options) {}

    /**
     * @return list<array{id: int, name: string, class_teacher_of: list<string>, sections: list<string>, subjects: list<string>, classes: int, planned: int, timetable: int}>
     */
    public function rows(?int $branchLimit): array
    {
        $tenantId = $this->context->current()?->getKey();
        $staff = collect($this->teachers->options($branchLimit));
        $ids = $staff->pluck('id');

        // Next year's copies of the same classes are not more work now.
        $current = $this->options->currentSessionId();
        $classes = MadrasaClass::query()->active()->with('academicSessions:id')->get(['id', 'name', 'session', 'academic_session_id', 'class_teacher_id'])
            ->filter(fn (MadrasaClass $class): bool => $current === null || $this->options->otherSession($class) === null)->keyBy('id');
        $sections = StudentSection::query()->where('is_active', true)->whereIn('class_id', $classes->keys())
            ->where(fn ($query) => $query->whereIn('teacher_id', $ids)->orWhereIn('assistant_teacher_id', $ids))
            ->get(['id', 'name', 'class_id', 'teacher_id', 'assistant_teacher_id']);
        $subjects = Subject::query()->active()->whereIn('teacher_id', $ids)->with('classes:id')->orderBy('name')->get();
        $rights = DB::table('teacher_class')->where('tenant_id', $tenantId)->whereIn('user_id', $ids)->whereIn('class_id', $classes->keys())
            ->distinct()->get(['user_id', 'class_id'])->groupBy('user_id');
        $slots = DB::table('timetable_slots')->where('tenant_id', $tenantId)->whereIn('teacher_id', $ids)->whereIn('class_id', $classes->keys())
            ->selectRaw('teacher_id, count(*) as total')->groupBy('teacher_id')->pluck('total', 'teacher_id');

        return array_values($staff->map(function (array $teacher) use ($classes, $sections, $subjects, $rights, $slots): array {
            // Every class a subject is taught in: its own, and those it is shared with.
            $places = $subjects->where('teacher_id', $teacher['id'])->mapWithKeys(fn (Subject $subject): array => [
                $subject->id => $classes->only([$subject->class_id, ...$subject->classes->modelKeys()])->count(),
            ])->filter();
            $own = $subjects->whereIn('id', $places->keys());

            return [
                'id' => $teacher['id'],
                'name' => $teacher['name'],
                'class_teacher_of' => $this->names($classes->where('class_teacher_id', $teacher['id'])->pluck('name')),
                'sections' => $this->names($sections
                    ->filter(fn (StudentSection $section): bool => in_array($teacher['id'], [$section->teacher_id, $section->assistant_teacher_id], true))
                    ->map(fn (StudentSection $section): string => "{$classes[$section->class_id]->name} · {$section->name}")),
                'subjects' => $this->names($own->pluck('name')),
                'classes' => $rights->get($teacher['id'], collect())->count(),
                'planned' => (int) $own->sum(fn (Subject $subject): int => (int) $subject->weekly_periods * (int) $places[$subject->id]),
                'timetable' => (int) ($slots[$teacher['id']] ?? 0),
            ];
        })->all());
    }

    /**
     * Every role of these classes, and who has it. A subject that several
     * classes share stands in each of them, with the names of the others.
     *
     * @param  array<int, int>  $classIds  Only classes the reader may see: no other class is named.
     * @return list<array{id: int, name: string, session_ids: list<int>, other_session: string|null, department: string|null, department_id: int|null, branch: string|null, branch_id: int|null, teacher: Holder, sections: list<array{id: int, name: string, teacher: Holder, assistant: Holder}>, subjects: list<array{id: int, name: string, teacher: Holder, periods: int|null, also_in: list<string>}>}>
     */
    public function board(array $classIds): array
    {
        $holder = fn (?User $teacher): ?array => $teacher === null ? null : ['id' => (int) $teacher->id, 'name' => (string) $teacher->name];
        $classes = MadrasaClass::query()->whereKey($classIds)->with(['academicSessions:id', 'department', 'branch:id,name', 'classTeacher:id,name'])
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $sections = StudentSection::query()->where('is_active', true)->whereIn('class_id', $classIds)->with(['teacher:id,name', 'assistantTeacher:id,name'])
            ->orderBy('sort_order')->orderBy('name')->get()->groupBy('class_id');
        $taught = Subject::idsByClass($classIds);
        $subjects = Subject::query()->whereKey($taught->flatten()->unique()->all())->with('teacher:id,name')
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();

        return array_values($classes->map(fn (MadrasaClass $class): array => [
            'id' => $class->id,
            'name' => $class->name,
            'session_ids' => $this->options->sessionIds($class),
            'other_session' => $this->options->otherSession($class),
            'department' => $class->department?->localName(),
            'department_id' => $class->department_id,
            'branch' => $class->branch?->name,
            'branch_id' => $class->branch_id,
            'teacher' => $holder($class->classTeacher),
            'sections' => array_values($sections->get($class->id, collect())->map(fn (StudentSection $section): array => [
                'id' => $section->id, 'name' => $section->name, 'teacher' => $holder($section->teacher), 'assistant' => $holder($section->assistantTeacher),
            ])->all()),
            'subjects' => array_values($subjects->whereIn('id', $taught->get($class->id, []))->map(fn (Subject $subject): array => [
                'id' => $subject->id, 'name' => $subject->name, 'teacher' => $holder($subject->teacher), 'periods' => $subject->weekly_periods,
                'also_in' => array_values($classes->filter(fn (MadrasaClass $other): bool => $other->id !== $class->id && in_array($subject->id, $taught->get($other->id, []), true))
                    ->map(fn (MadrasaClass $other): string => $other->name)->all()),
            ])->all()),
        ])->all());
    }

    /**
     * @param  iterable<string>  $names
     * @return list<string>
     */
    private function names(iterable $names): array
    {
        return array_values(collect($names)->unique()->sort()->all());
    }
}
