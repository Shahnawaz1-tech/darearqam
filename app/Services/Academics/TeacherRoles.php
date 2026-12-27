<?php

namespace App\Services\Academics;

use App\Models\MadrasaClass;
use App\Models\SectionSubject;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives teachers their roles: one role on the board, or the same role in many
 * classes, sections and subjects at once. A role that somebody else has is
 * taken over only when the office said so.
 *
 * @phpstan-type Place array{class_id: int, section_ids: list<int>, subject_ids: list<int>}
 * @phpstan-type Post array{class: MadrasaClass, section: int|null, record: MadrasaClass|StudentSection|Subject, holder: int|null, others: list<int>, name: string}
 */
class TeacherRoles
{
    /** Roles that one person holds. "teacher" is the plain right to work in a class. */
    public const NAMED = ['class_teacher', 'section_teacher', 'assistant_teacher', 'subject_teacher'];

    public function __construct(
        private readonly TeacherAssignments $teachers,
        private readonly SectionSubjects $sections,
        private readonly AcademicLog $log,
    ) {}

    /** Gives one role to a teacher, or takes it away when there is none. */
    public function set(string $role, int $classId, ?int $sectionId, ?int $subjectId, ?int $teacherId, User $by): void
    {
        DB::transaction(function () use ($role, $classId, $sectionId, $subjectId, $teacherId, $by): void {
            $class = MadrasaClass::query()->whereKey($classId)->lockForUpdate()->firstOrFail();
            $this->mayBeNamed($teacherId, $class);
            $record = match ($role) {
                'class_teacher' => $class,
                'subject_teacher' => Subject::query()->findOrFail((int) $subjectId),
                default => StudentSection::query()->findOrFail((int) $sectionId),
            };
            if ($record instanceof Subject) {
                $this->mustBeTaught($record, $class, $sectionId);
            }

            $this->write($role, $class, $sectionId, $record, $teacherId);
            $this->teachers->syncMany($record instanceof Subject ? [$class->id, ...$this->classesOf($record)] : [$class->id], $by);
            $this->log->record($teacherId === null ? 'teacher_removed' : 'teacher_assigned', $record, $by, ['role' => $role, 'teacher_id' => $teacherId]);
        });
    }

    /**
     * One role in many places at once: all of them, or none.
     *
     * @param  list<Place>  $places
     * @return int How many roles are new.
     */
    public function give(string $role, int $teacherId, array $places, bool $replace, User $by): int
    {
        return DB::transaction(function () use ($role, $teacherId, $places, $replace, $by): int {
            $classes = MadrasaClass::query()->whereKey(array_column($places, 'class_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $wanted = [];
            foreach ($places as $at => $place) {
                $class = $classes->get($place['class_id']) ?? throw ValidationException::withMessages(["places.{$at}.class_id" => __('Choose a class from the list.')]);
                $this->mayBeNamed($teacherId, $class);
                $wanted = [...$wanted, ...$this->rolesOf($role, $class, $place, $at, $teacherId)];
            }

            $new = collect($wanted)->reject(fn (array $one): bool => $one['holder'] === $teacherId && $one['others'] === []);
            if ($new->isEmpty()) {
                throw ValidationException::withMessages(['places' => __('This teacher already has this work.')]);
            }
            $taken = $new->filter(fn (array $one): bool => $one['others'] !== [] || ($one['holder'] !== null && $one['holder'] !== $teacherId));
            if ($taken->isNotEmpty() && ! $replace) {
                throw ValidationException::withMessages(['replace' => $this->whoHasThem($taken)]);
            }

            $touched = $classes->modelKeys();
            foreach ($new as $one) {
                $this->write($role, $one['class'], $one['section'], $one['record'], $teacherId);
                $touched = $one['record'] instanceof Subject ? [...$touched, ...$this->classesOf($one['record'])] : $touched;
                $this->log->record('teacher_assigned', $one['record'], $by, ['role' => $role, 'teacher_id' => $teacherId]);
            }
            $this->teachers->syncMany($touched, $by);

            return $new->count();
        });
    }

    /**
     * @param  Place  $place
     * @return list<Post>
     */
    private function rolesOf(string $role, MadrasaClass $class, array $place, int $at, int $teacherId): array
    {
        $one = fn (MadrasaClass|StudentSection|Subject $record, ?int $section, ?int $holder, string $name): array => [
            'class' => $class, 'section' => $section, 'record' => $record, 'holder' => $holder, 'others' => [], 'name' => $name,
        ];
        if ($role === 'class_teacher') {
            return [$one($class, null, $class->class_teacher_id, $class->name)];
        }
        if ($role === 'teacher') {
            return [$one($class, null, $this->teachers->isExtraTeacher($class, $teacherId) ? $teacherId : null, $class->name)];
        }

        $sections = StudentSection::query()->where('class_id', $class->id)->where('is_active', true)->whereKey($place['section_ids'])->orderBy('name')->get();
        if ($sections->count() !== count($place['section_ids'])) {
            throw ValidationException::withMessages(["places.{$at}.section_ids" => __('This section is not in the chosen class.')]);
        }
        if ($role !== 'subject_teacher') {
            if ($sections->isEmpty()) {
                throw ValidationException::withMessages(["places.{$at}.section_ids" => __('Choose the sections of :class.', ['class' => $class->name])]);
            }

            return array_values($sections->toBase()->map(fn (StudentSection $section): array => $one(
                $section, $section->id, $role === 'section_teacher' ? $section->teacher_id : $section->assistant_teacher_id, "{$class->name} {$section->name}",
            ))->all());
        }

        $subjects = Subject::query()->active()->whereKey($place['subject_ids'])->orderBy('name')->get();
        if ($subjects->isEmpty() || $subjects->count() !== count($place['subject_ids'])) {
            throw ValidationException::withMessages(["places.{$at}.subject_ids" => __('Choose the subjects of :class.', ['class' => $class->name])]);
        }

        $roles = [];
        foreach ($subjects as $subject) {
            if ($sections->isEmpty()) {
                $this->mustBeTaught($subject, $class, null, "places.{$at}.subject_ids");
                // Other teachers of single sections would lose them.
                $others = array_values(SectionSubject::query()->where('subject_id', $subject->id)->whereNotNull('teacher_id')
                    ->whereIn('section_id', StudentSection::query()->where('class_id', $class->id)->where('is_active', true)->select('id'))->pluck('teacher_id')->map(intval(...))->unique()->all());
                $roles[] = [...$one($subject, null, $subject->teacher_id, "{$class->name} – {$subject->name}"), 'others' => $others];
            }
            foreach ($sections as $section) {
                $this->mustBeTaught($subject, $class, $section->id, "places.{$at}.subject_ids");
                $roles[] = $one($subject, $section->id, $this->sections->teacherIn($subject, $section->id), "{$class->name} {$section->name} – {$subject->name}");
            }
        }

        return $roles;
    }

    private function write(string $role, MadrasaClass $class, ?int $sectionId, MadrasaClass|StudentSection|Subject $record, ?int $teacherId): void
    {
        match (true) {
            $record instanceof Subject => $sectionId === null
                ? $this->subjectTeacher($record, $class, $teacherId)
                : $this->sections->setTeacher($record, $sectionId, $teacherId),
            $record instanceof StudentSection => $this->sectionTeacher($record, $role, $teacherId),
            $role === 'teacher' => $this->teachers->addExtraTeacher($class, (int) $teacherId),
            default => $record->update(['class_teacher_id' => $teacherId]),
        };
    }

    private function sectionTeacher(StudentSection $section, string $role, ?int $teacherId): void
    {
        [$column, $other] = $role === 'section_teacher' ? ['teacher_id', 'assistant_teacher_id'] : ['assistant_teacher_id', 'teacher_id'];
        if ($teacherId !== null && $section->getAttribute($other) === $teacherId) {
            throw ValidationException::withMessages(['user_id' => __('This teacher already has the other role in this section.')]);
        }
        $section->update([$column => $teacherId]);
    }

    /** The one teacher of the subject, in every section of this class. */
    private function subjectTeacher(Subject $subject, MadrasaClass $class, ?int $teacherId): void
    {
        $before = $subject->teacher_id;
        $subject->update(['teacher_id' => $teacherId]);
        $this->sections->clearTeachers($subject, $class);
        if ($before !== null && $before !== $teacherId) {
            DB::table('teacher_subject')->where('tenant_id', $subject->tenant_id)->where('subject_id', $subject->id)->where('teacher_id', $before)->delete();
        }
        if ($teacherId !== null) {
            DB::table('teacher_subject')->insertOrIgnore([
                'tenant_id' => $subject->tenant_id, 'teacher_id' => $teacherId, 'subject_id' => $subject->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function mayBeNamed(?int $teacherId, MadrasaClass $class): void
    {
        $refusal = $teacherId === null ? null : $this->teachers->refuse($teacherId, $class->branch_id);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['user_id' => $refusal]);
        }
    }

    private function mustBeTaught(Subject $subject, MadrasaClass $class, ?int $sectionId, string $field = 'subject_id'): void
    {
        if (! Subject::query()->whereKey($subject->id)->taughtTo($class->id, $sectionId, anySection: $sectionId === null)->exists()) {
            throw ValidationException::withMessages([$field => $sectionId === null
                ? __('This subject is not taught in the chosen class.')
                : __('This section does not learn :subject.', ['subject' => $subject->name])]);
        }
    }

    /** @return list<int> */
    private function classesOf(Subject $subject): array
    {
        return array_values(array_unique([$subject->class_id, ...$subject->classes()->pluck('classes.id')->map(intval(...))->all()]));
    }

    /** @param Collection<int, Post> $taken */
    private function whoHasThem(Collection $taken): string
    {
        $names = User::query()->whereKey($taken->flatMap(fn (array $one): array => [$one['holder'], ...$one['others']])->filter()->unique()->all())->pluck('name', 'id');
        $list = $taken->map(fn (array $one): string => $one['name'].' ('.collect([$one['holder'], ...$one['others']])->filter()->unique()->map(fn (int $id): string => (string) ($names[$id] ?? ''))->implode(', ').')');

        return (string) __('Somebody else has this work now: :list', ['list' => $list->take(8)->implode('; ').($list->count() > 8 ? '…' : '')]);
    }
}
