<?php

namespace App\Services\Academics;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** How much each teacher has to do in the current session, counted from the roles that are open now. */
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
     * Roles nobody has yet.
     *
     * @param  array<int, int>  $classIds
     * @return array{classes: list<array{id: int, name: string}>, sections: list<array{id: int, class_id: int, name: string}>, subjects: list<array{id: int, class_id: int, name: string}>}
     */
    public function vacancies(array $classIds): array
    {
        $classes = MadrasaClass::query()->whereKey($classIds)->with('academicSessions:id')->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'session', 'academic_session_id', 'class_teacher_id'])->keyBy('id');
        $names = $classes->map(fn (MadrasaClass $class): string => ($session = $this->options->otherSession($class)) === null ? $class->name : "{$class->name} ({$session})");

        return [
            'classes' => array_values($classes->whereNull('class_teacher_id')->map(fn (MadrasaClass $class): array => ['id' => $class->id, 'name' => $names[$class->id]])->all()),
            'sections' => array_values(StudentSection::query()->where('is_active', true)->whereNull('teacher_id')->whereIn('class_id', $classIds)->orderBy('name')->get()
                ->map(fn (StudentSection $section): array => ['id' => $section->id, 'class_id' => $section->class_id, 'name' => "{$names[$section->class_id]} · {$section->name}"])->all()),
            'subjects' => array_values(Subject::query()->active()->whereNull('teacher_id')->whereIn('class_id', $classIds)->orderBy('name')->get()
                ->map(fn (Subject $subject): array => ['id' => $subject->id, 'class_id' => $subject->class_id, 'name' => "{$names[$subject->class_id]} · {$subject->name}"])->all()),
        ];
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
