<?php

namespace App\Services\Academics;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Who teaches a subject in a class or in one section of it, from the timetable,
 * the subject, the section and the class. Lessons and exam marks ask the same
 * question here, so both get the same answer.
 *
 * @phpstan-type Place array{class: MadrasaClass, section: StudentSection|null, subject: Subject}
 */
class SubjectTeachers
{
    public function __construct(private readonly TeacherAssignments $people, private readonly TenantContext $context) {}

    /**
     * The teachers of each place, the likeliest first. Where nobody is named for
     * the subject it is the section or class teacher, else anyone who may open
     * the class. The classes need their sections loaded.
     *
     * @template TKey of array-key
     *
     * @param  Collection<TKey, Place>  $places
     * @return array<TKey, list<int>>
     */
    public function of(Collection $places): array
    {
        if ($places->isEmpty()) {
            return [];
        }
        $int = fn ($id): int => (int) $id;
        $tenantId = $this->context->current()?->getKey();
        $classIds = $places->map(fn (array $place): int => $place['class']->id)->unique()->values();
        $subjectIds = $places->map(fn (array $place): int => $place['subject']->id)->unique()->values();

        $members = $this->people->members()->get(['users.id', 'tenant_user.branch_id'])
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => $row->branch_id === null ? null : (int) $row->branch_id])->all();
        $slots = DB::table('timetable_slots')->where('tenant_id', $tenantId)->whereIn('class_id', $classIds)->whereNotNull('teacher_id')
            ->get(['class_id', 'section_id', 'subject_id', 'teacher_id'])->groupBy('class_id');
        $rights = DB::table('teacher_class')->where('tenant_id', $tenantId)->whereIn('class_id', $classIds)->get(['class_id', 'user_id'])->groupBy('class_id');
        $shared = DB::table('teacher_subject')->where('tenant_id', $tenantId)->whereIn('subject_id', $subjectIds)->get(['subject_id', 'teacher_id'])->groupBy('subject_id');

        // Sections where somebody else takes the subject.
        $own = DB::table('section_subject')->join('student_sections', 'student_sections.id', '=', 'section_subject.section_id')
            ->where('section_subject.tenant_id', $tenantId)->whereNotNull('section_subject.teacher_id')
            ->whereIn('section_subject.subject_id', $subjectIds)->whereIn('student_sections.class_id', $classIds)->where('student_sections.is_active', true)
            ->get(['student_sections.class_id', 'section_subject.section_id', 'section_subject.subject_id', 'section_subject.teacher_id']);

        return $places->map(function (array $place) use ($int, $members, $slots, $rights, $shared, $own): array {
            ['class' => $class, 'section' => $section, 'subject' => $subject] = $place;
            $branchId = $section->branch_id ?? $class->branch_id;
            $here = $own->filter(fn (stdClass $row): bool => (int) $row->class_id === $class->id && (int) $row->subject_id === $subject->id
                && ($section === null || (int) $row->section_id === $section->id))->pluck('teacher_id')->map($int);
            // In a section with a teacher of its own, the teacher of the subject does not teach.
            $usual = $section !== null && $here->isNotEmpty() ? collect()
                : $shared->get($subject->id, collect())->pluck('teacher_id')->map($int)->push((int) $subject->teacher_id);
            $classSlots = $slots->get($class->id, collect());
            $mayOpen = $rights->get($class->id, collect())->pluck('user_id')->merge($classSlots->pluck('teacher_id'))
                ->push($class->class_teacher_id, $subject->teacher_id)->merge($here)->filter()->map($int);

            $named = $classSlots
                ->filter(fn (stdClass $slot): bool => (int) $slot->subject_id === $subject->id
                    && ($section === null || $slot->section_id === null || (int) $slot->section_id === $section->id))
                ->pluck('teacher_id')->map($int)
                ->merge($here)
                ->merge($usual->filter(fn (int $id): bool => $id === (int) $subject->teacher_id || $mayOpen->contains($id)))
                ->filter();
            $clean = fn (Collection $ids): array => array_values($ids->unique()
                ->filter(fn (int $id): bool => array_key_exists($id, $members) && ($members[$id] === null || $branchId === null || $members[$id] === $branchId))->all());

            $named = $clean($named);
            $leads = $named === [] ? $clean(collect($this->leads($class, $section))) : [];

            return $named !== [] ? $named : ($leads !== [] ? $leads : $clean($mayOpen));
        })->all();
    }

    /**
     * The section and class teacher look after every subject of their class.
     *
     * @return list<int>
     */
    public function leads(MadrasaClass $class, ?StudentSection $section): array
    {
        $sections = $section === null
            ? $class->sections->flatMap(fn (StudentSection $one): array => [$one->teacher_id, $one->assistant_teacher_id])
            : collect([$section->teacher_id, $section->assistant_teacher_id]);

        return array_values($sections->push($class->class_teacher_id)->filter()->map(fn ($id): int => (int) $id)->unique()->all());
    }
}
