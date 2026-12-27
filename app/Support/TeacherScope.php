<?php

namespace App\Support;

use App\Models\Subject;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a teacher teaches: a list of class, section and subject. No section means
 * the whole class, and no subject means any subject. It is the one place that
 * decides this, for the lists, the forms and the checks behind them.
 *
 * @phpstan-type Lesson array{class: int, section: int|null, subject: int|null}
 */
class TeacherScope
{
    /** Roles that are about the students, not about one subject. */
    private const ANY_SUBJECT = ['class_teacher', 'section_teacher', 'assistant_teacher', 'teacher'];

    public function __construct(private readonly TenantContext $context) {}

    /** @return Collection<int, Lesson> */
    public function lessons(User $user): Collection
    {
        $tenantId = $this->context->current()?->getKey();
        if ($tenantId === null) {
            return collect();
        }

        $mine = fn (string $table, string $column): Builder => DB::table($table)->where('tenant_id', $tenantId)->where($column, $user->id);
        $rights = $mine('teacher_class', 'user_id')->get(['class_id', 'course_id', 'is_automatic'])->groupBy(fn (object $row): int => (int) $row->class_id);
        $roles = $mine('teacher_assignments', 'user_id')->whereNull('ended_on')->whereIn('class_id', $rights->keys())
            ->get(['class_id', 'section_id', 'subject_id', 'role'])->groupBy(fn (object $row): int => (int) $row->class_id);
        $id = fn (mixed $value): ?int => $value === null ? null : (int) $value;

        $lessons = collect();
        foreach ($rights as $classId => $rows) {
            $given = $rows->contains(fn (object $row): bool => ! $row->is_automatic || $row->course_id !== null);
            // A right that came with a role reaches as far as the role does.
            if ($given || ! $roles->has($classId)) {
                $lessons->push(['class' => (int) $classId, 'section' => null, 'subject' => null]);
            }
            foreach ($roles->get($classId, collect()) as $role) {
                $lessons->push(['class' => (int) $classId, 'section' => $id($role->section_id), 'subject' => in_array($role->role, self::ANY_SUBJECT, true) ? null : $id($role->subject_id)]);
            }
        }
        foreach ($mine('timetable_slots', 'teacher_id')->distinct()->get(['class_id', 'section_id', 'subject_id']) as $slot) {
            $lessons->push(['class' => (int) $slot->class_id, 'section' => $id($slot->section_id), 'subject' => $id($slot->subject_id)]);
        }
        foreach ($mine('courses', 'teacher_id')->whereNotNull('class_id')->distinct()->pluck('class_id') as $classId) {
            $lessons->push(['class' => (int) $classId, 'section' => null, 'subject' => null]);
        }

        return $lessons->unique(fn (array $lesson): string => implode('|', [$lesson['class'], $lesson['section'], $lesson['subject']]))->values();
    }

    /**
     * Classes with all their students, and single sections of other classes.
     *
     * @return array{classes: list<int>, sections: list<int>}
     */
    public function places(User $user): array
    {
        $lessons = $this->lessons($user);
        $whole = $lessons->whereNull('section')->pluck('class')->unique();

        return [
            'classes' => array_values($whole->all()),
            'sections' => array_values($lessons->whereNotNull('section')->whereNotIn('class', $whole)->pluck('section')->unique()->all()),
        ];
    }

    /**
     * The sections a teacher is held to, for each class. A class that is not
     * listed is theirs as a whole.
     *
     * @return array<int, list<int>>
     */
    public function sectionLimits(User $user): array
    {
        return $this->limits($user, 'section');
    }

    /**
     * The subjects a teacher is held to, for each class. A class that is not
     * listed is theirs with every subject.
     *
     * @return array<int, list<int>>
     */
    public function subjectLimits(User $user): array
    {
        return $this->limits($user, 'subject');
    }

    /**
     * Where they take a subject: each class, with the sections or null for the
     * whole class. A class the subject is not taught in is not listed.
     *
     * @return array<int, list<int>|null>
     */
    public function takes(User $user, Subject $subject): array
    {
        $classIds = array_values(array_unique([$subject->class_id, ...$subject->classes->modelKeys()]));
        $lessons = $this->lessons($user)->whereIn('class', $classIds)
            ->filter(fn (array $lesson): bool => $lesson['subject'] === null || $lesson['subject'] === $subject->id)->groupBy('class');
        if ($lessons->isEmpty() && $subject->teacher_id === $user->id) {
            return [$subject->class_id => null];
        }

        $limits = Subject::sectionsByClass($classIds);
        $places = [];
        foreach ($lessons as $classId => $own) {
            $learn = $limits[$classId][$subject->id] ?? null;
            $sections = $own->contains(fn (array $lesson): bool => $lesson['section'] === null) ? null : array_values($own->pluck('section')->unique()->all());
            $sections = $sections === null || $learn === null ? $sections ?? $learn : array_values(array_intersect($sections, $learn));
            if ($sections !== []) {
                $places[(int) $classId] = $sections;
            }
        }

        return $places;
    }

    /**
     * The subjects of a teacher: those they were given, and every subject of a
     * class or section that is theirs without naming one.
     *
     * @return list<int>
     */
    public function subjectIds(User $user): array
    {
        $lessons = $this->lessons($user);
        $any = $lessons->whereNull('subject');
        $taught = Subject::idsByClass($any->pluck('class')->unique()->values()->all(), onlyActive: false);
        $limits = Subject::sectionsByClass($taught->keys()->all());
        $ids = $lessons->pluck('subject')->filter()->merge(Subject::query()->where('teacher_id', $user->id)->pluck('id'));
        foreach ($any->groupBy('class') as $classId => $own) {
            $whole = $own->contains(fn (array $lesson): bool => $lesson['section'] === null);
            $ids = $ids->merge(array_filter($taught->get($classId, []), fn (int $id): bool => $whole || ! isset($limits[$classId][$id])
                || array_intersect($limits[$classId][$id], $own->pluck('section')->all()) !== []));
        }

        return array_values($ids->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }

    /** May they teach this subject to this section? Without a subject, any lesson there counts. */
    public function covers(User $user, int $classId, ?int $sectionId, ?int $subjectId): bool
    {
        return $this->lessons($user)->contains(fn (array $lesson): bool => $lesson['class'] === $classId
            && ($lesson['section'] === null || $lesson['section'] === $sectionId)
            && ($subjectId === null || $lesson['subject'] === null || $lesson['subject'] === $subjectId));
    }

    /**
     * @param  'section'|'subject'  $what
     * @return array<int, list<int>>
     */
    private function limits(User $user, string $what): array
    {
        return $this->lessons($user)->groupBy('class')
            ->reject(fn (Collection $lessons): bool => $lessons->contains(fn (array $lesson): bool => $lesson[$what] === null))
            ->map(fn (Collection $lessons): array => array_values($lessons->pluck($what)->unique()->all()))
            ->all();
    }
}
