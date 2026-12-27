<?php

namespace App\Services\Academics;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use App\Models\StudentSection;
use App\Models\StudentStatusHistory;
use App\Models\Subject;
use App\Models\User;
use App\Services\StudentPlacementCapacity;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The one way a student gets, changes or gives up a place in a class. The
 * student's record, the enrollment, the capacity and the history always change
 * together. Callers check that the user may manage the student.
 *
 * @phpstan-type Options array{date?: string|null, reason?: string|null, override?: bool, batch?: string|null}
 */
class StudentPlacements
{
    /** What becomes of the place a student had before. */
    private const CLOSED_AS = [
        'promoted' => 'promoted', 'repeated' => 'repeated', 'class_transfer' => 'transferred',
        're_admitted' => 'withdrawn', 'enrolled' => 'transferred',
    ];

    /** Kinds that may go on with an earlier place in the same class and session. */
    private const MAY_RETURN = ['class_transfer', 're_admitted', 'enrolled'];

    private const LOG = [
        'promoted' => ['student_promoted', 'Student promoted to a new class'],
        'repeated' => ['student_repeated', 'Student kept in the class for another session'],
        'class_transfer' => ['student_transferred', 'Student transferred to another class'],
        're_admitted' => ['student_readmitted', 'Student re-admitted'],
        'enrolled' => ['student_enrolled', 'Student placed in a class'],
        'section_transfer' => ['student_section_changed', 'Student moved to another section'],
        'completed' => ['student_completed', 'Student finished the madrasa'],
        'withdrawn' => ['student_withdrawn', 'Student withdrawn from the class'],
    ];

    private const NOWHERE = ['session' => null, 'class' => null, 'section' => null];

    public function __construct(private readonly StudentPlacementCapacity $capacity, private readonly TenantContext $context) {}

    /**
     * @param  'promoted'|'repeated'|'class_transfer'|'re_admitted'|'enrolled'  $kind
     * @param  Options  $options
     */
    public function place(Student $student, AcademicSession $session, int $classId, ?int $sectionId, string $kind, User $by, array $options = []): StudentPlacement
    {
        return DB::transaction(function () use ($student, $session, $classId, $sectionId, $kind, $by, $options): StudentPlacement {
            $student = $this->lock($student);
            $this->check($student, $session, $classId, $sectionId, $by);
            $this->ensureMayOverride($by, $options);

            $before = $this->active($student);
            $earlier = $this->inSession($student, $session)->where('class_id', $classId)->first();
            $here = $before !== null && $earlier !== null && $before->is($earlier);

            // Another section of the same class is not a new place.
            if ($kind === 'class_transfer' && $here && $sectionId !== null && $before->section_id !== $sectionId) {
                return $this->changeSection($student, $sectionId, $by, $options);
            }
            $returns = in_array($kind, self::MAY_RETURN, true) && (! $here || $student->status !== 'active');
            if ($earlier !== null && ! $returns) {
                throw ValidationException::withMessages([
                    'class_id' => __('This student already has an enrollment for the selected class and academic session.'),
                ]);
            }

            $this->capacity->ensureAvailable($classId, $sectionId, $student->id, (bool) ($options['override'] ?? false));

            $date = $this->date($options);
            $this->closeActive($student, self::CLOSED_AS[$kind], $date, except: $earlier);
            $place = [
                'section_id' => $sectionId, 'branch_id' => $student->branch_id, 'academic_session_id' => $session->id, 'status' => 'active', 'ended_at' => null,
            ];
            if ($earlier !== null) {
                $earlier->update($place);
            }
            $enrollment = $earlier ?? StudentEnrollment::create([
                ...$place,
                'student_id' => $student->id,
                'class_id' => $classId,
                'academic_year' => $session->name,
                'started_at' => $date,
                'created_by' => $by->id,
            ]);

            $from = $kind === 'enrolled' ? self::NOWHERE : $this->position($student, $before);
            $status = $student->status;
            $student->update([
                'class_id' => $classId,
                'section_id' => $sectionId,
                'academic_year' => $session->name,
                'academic_session_id' => $session->id,
                'session' => $session->name,
                'status' => 'active',
                'updated_by' => $by->id,
            ]);
            $this->alignSubjects($student);
            $this->statusChanged($student, $status, $options['reason'] ?? self::LOG[$kind][1], $by);
            $this->activity($student, $kind, $by);

            return $this->record($student, $kind, $from, ['session' => $session->id, 'class' => $classId, 'section' => $sectionId], $enrollment, $date, $options, $by);
        });
    }

    /** @param Options $options */
    public function changeSection(Student $student, int $sectionId, User $by, array $options = []): StudentPlacement
    {
        return DB::transaction(function () use ($student, $sectionId, $by, $options): StudentPlacement {
            $student = $this->lock($student);
            $enrollment = $this->active($student);
            if ($student->status !== 'active' || $enrollment === null || $enrollment->class_id === null) {
                throw ValidationException::withMessages(['section_id' => __('Only a student with a place in a class can change the section.')]);
            }
            if ($enrollment->section_id === $sectionId && $student->section_id === $sectionId) {
                throw ValidationException::withMessages(['section_id' => __('The student is already in this section.')]);
            }
            $this->checkSection($student, $enrollment->class_id, $sectionId);
            $this->ensureMayOverride($by, $options);
            $this->capacity->ensureSectionAvailable($enrollment->class_id, $sectionId, $student->id, (bool) ($options['override'] ?? false));

            $from = $this->position($student, $enrollment);
            $enrollment->update(['section_id' => $sectionId]);
            $student->update(['section_id' => $sectionId, 'updated_by' => $by->id]);
            $this->activity($student, 'section_transfer', $by);

            return $this->record($student, 'section_transfer', $from, [...$from, 'section' => $sectionId], $enrollment, $this->date($options), $options, $by);
        });
    }

    /**
     * The student gives up the place: finished, or left. The class stays on the
     * record as the last one.
     *
     * @param  'completed'|'withdrawn'  $kind
     * @param  Options  $options
     */
    public function leave(Student $student, string $kind, User $by, array $options = []): StudentPlacement
    {
        return DB::transaction(function () use ($student, $kind, $by, $options): StudentPlacement {
            $student = $this->lock($student);
            $enrollment = $this->active($student);
            if ($enrollment === null) {
                throw ValidationException::withMessages(['student' => __('This student has no place in a class now.')]);
            }

            $date = $this->date($options);
            $from = $this->position($student, $enrollment);
            $this->closeActive($student, $kind, $date);
            $status = $student->status;
            $student->update([
                'status' => $kind === 'completed' ? 'graduated' : 'withdrawn',
                'date_of_leaving' => $date,
                'leaving_reason' => $options['reason'] ?? $student->getAttribute('leaving_reason'),
                'updated_by' => $by->id,
            ]);
            $this->statusChanged($student, $status, $options['reason'] ?? self::LOG[$kind][1], $by);
            $this->activity($student, $kind, $by);

            return $this->record($student, $kind, $from, self::NOWHERE, $enrollment, $date, $options, $by);
        });
    }

    /**
     * The student's form changed the record itself. This keeps the enrollment
     * and the history in step with it.
     *
     * @param  array{status: string|null, session: int|null, class: int|null, section: int|null}  $before
     */
    public function follow(Student $student, array $before, User $by): void
    {
        $now = $this->position($student, null);
        $moved = $now['class'] !== $before['class'] || $now['session'] !== $before['session'];
        $from = ['session' => $before['session'], 'class' => $before['class'], 'section' => $before['section']];
        $date = $this->today();

        $left = ['graduated' => 'completed', 'withdrawn' => 'withdrawn', 'transferred' => 'transferred'][$student->status] ?? null;
        if ($left !== null) {
            $enrollment = $this->active($student);
            if ($enrollment !== null) {
                $this->closeActive($student, $left, $date);
                $this->record($student, $left === 'completed' ? 'completed' : 'withdrawn', $from, self::NOWHERE, $enrollment, $date, [], $by);
            }

            return;
        }

        $enrollment = $this->active($student);
        if ($student->status === 'active' && $enrollment === null && $now['class'] !== null) {
            // Back in the class they had left: the same place goes on.
            $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->where('class_id', $now['class'])
                ->where('academic_year', $student->academic_year)->first();
            if ($enrollment === null) {
                return;
            }
            $enrollment->update(['status' => 'active', 'ended_at' => null, 'section_id' => $student->section_id, 'branch_id' => $student->branch_id]);
            $this->record($student, 're_admitted', self::NOWHERE, $now, $enrollment, $date, [], $by);

            return;
        }
        if ($enrollment === null || $enrollment->class_id !== $now['class']) {
            return;
        }

        if ($moved || $before['status'] === 'pending_admission') {
            $kind = match (true) {
                $before['status'] === 'pending_admission' || $before['class'] === null => 'enrolled',
                $now['session'] !== $before['session'] => 'promoted',
                default => 'class_transfer',
            };
            $this->record($student, $kind, $kind === 'enrolled' ? self::NOWHERE : $from, $now, $enrollment, $enrollment->started_at->toDateString(), [], $by);
        } elseif ($enrollment->section_id !== $now['section']) {
            $enrollment->update(['section_id' => $now['section']]);
            $this->record($student, 'section_transfer', $from, $now, $enrollment, $date, [], $by);
        }
        if ($enrollment->branch_id !== $this->id($student->branch_id)) {
            $enrollment->update(['branch_id' => $student->branch_id]);
        }
    }

    /** The first place of a student who was admitted on the ordinary form. */
    public function admitted(Student $student, StudentEnrollment $enrollment, User $by): void
    {
        $this->record(
            $student, 'enrolled', self::NOWHERE, $this->position($student, $enrollment),
            $enrollment, $enrollment->started_at->toDateString(), [], $by,
        );
    }

    public function active(Student $student): ?StudentEnrollment
    {
        return StudentEnrollment::query()->active()->where('student_id', $student->id)->latest('started_at')->latest('id')->first();
    }

    /** Is this class, section and session a right one for this student? */
    public function check(Student $student, AcademicSession $session, int $classId, ?int $sectionId, User $by): void
    {
        $class = MadrasaClass::query()->findOrFail($classId);
        Gate::forUser($by)->authorize('view', $class);

        if (! $class->is_active) {
            throw ValidationException::withMessages(['class_id' => __('Only active classes can receive students.')]);
        }
        if ($class->branch_id !== null && $class->branch_id !== $student->branch_id) {
            throw ValidationException::withMessages(['class_id' => __("The selected class does not belong to the student's branch.")]);
        }

        $sessionMatches = $class->academic_session_id === $session->id
            || $class->academicSessions()->whereKey($session->id)->exists()
            || in_array($class->session, [$session->name, $session->code], true);
        if (! $sessionMatches) {
            throw ValidationException::withMessages(['academic_session_id' => __('The selected class is not assigned to this academic session.')]);
        }

        $hasActiveSections = $class->sections()->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $student->branch_id))
            ->exists();
        if ($sectionId === null && $hasActiveSections) {
            throw ValidationException::withMessages(['section_id' => __('Select an active section for the selected class.')]);
        }
        if ($sectionId !== null) {
            $this->checkSection($student, $classId, $sectionId);
        }
    }

    /**
     * Enrollments of a student in one session, by the session or, for old
     * records, by its name.
     *
     * @return Builder<StudentEnrollment>
     */
    public function inSession(Student $student, AcademicSession $session): Builder
    {
        return StudentEnrollment::query()->where('student_id', $student->id)
            ->where(fn (Builder $query) => $query->where('academic_session_id', $session->id)->orWhere('academic_year', $session->name));
    }

    private function checkSection(Student $student, int $classId, int $sectionId): void
    {
        $section = StudentSection::query()->whereKey($sectionId)->where('class_id', $classId)->where('is_active', true)->first();
        if ($section === null) {
            throw ValidationException::withMessages(['section_id' => __('The selected active section does not belong to the selected class.')]);
        }
        if ($section->branch_id !== null && $section->branch_id !== $student->branch_id) {
            throw ValidationException::withMessages(['section_id' => __("The selected section does not belong to the student's branch.")]);
        }
    }

    /** @param Options $options */
    private function ensureMayOverride(User $by, array $options): void
    {
        if (($options['override'] ?? false) && ! $by->isMadrasaAdmin()) {
            throw ValidationException::withMessages([
                'capacity_override' => __('Only a madrasa administrator can override class or section capacity.'),
            ]);
        }
    }

    private function lock(Student $student): Student
    {
        $this->capacity->queue();

        return Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
    }

    private function closeActive(Student $student, string $status, string $date, ?StudentEnrollment $except = null): void
    {
        StudentEnrollment::query()->active()->where('student_id', $student->id)
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except?->id))
            ->get()
            ->each(fn (StudentEnrollment $enrollment) => $enrollment->update([
                'status' => $status,
                // A place cannot end before it began.
                'ended_at' => max($date, $enrollment->started_at->toDateString()),
            ]));
    }

    /**
     * Chosen subjects belong to a class. In a new class the student takes its
     * compulsory subjects, and keeps a chosen one that is taught there too.
     */
    private function alignSubjects(Student $student): void
    {
        if (! $student->wasChanged('class_id') || ! $student->subjects()->exists()) {
            return;
        }

        $taught = Subject::query()->whereKey(Subject::idsByClass([(int) $student->class_id])->flatten()->all())->get(['id', 'is_compulsory']);
        $keep = $student->subjects()->pluck('subjects.id')->intersect($taught->pluck('id'))
            ->merge($taught->where('is_compulsory', true)->pluck('id'))->unique();

        $student->subjects()->syncWithPivotValues($keep->all(), ['tenant_id' => $student->tenant_id]);
    }

    /** @return array{session: int|null, class: int|null, section: int|null} */
    private function position(Student $student, ?StudentEnrollment $enrollment): array
    {
        return [
            'session' => $enrollment === null ? $this->id($student->academic_session_id) : $this->id($enrollment->academic_session_id ?? $student->academic_session_id),
            'class' => $this->id($enrollment === null ? $student->class_id : $enrollment->class_id),
            'section' => $this->id($enrollment === null ? $student->section_id : $enrollment->section_id),
        ];
    }

    private function id(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param  array{session: int|null, class: int|null, section: int|null}  $from
     * @param  array{session: int|null, class: int|null, section: int|null}  $to
     * @param  Options  $options
     */
    private function record(Student $student, string $kind, array $from, array $to, ?StudentEnrollment $enrollment, string $date, array $options, User $by): StudentPlacement
    {
        return StudentPlacement::create([
            'student_id' => $student->id,
            'branch_id' => $student->branch_id,
            'enrollment_id' => $enrollment?->id,
            'batch_id' => $options['batch'] ?? null,
            'kind' => $kind,
            'from_session_id' => $from['session'],
            'to_session_id' => $to['session'],
            'from_class_id' => $from['class'],
            'to_class_id' => $to['class'],
            'from_section_id' => $from['section'],
            'to_section_id' => $to['section'],
            'effective_on' => $date,
            'reason' => $options['reason'] ?? null,
            'created_by' => $by->id,
        ]);
    }

    private function statusChanged(Student $student, ?string $previous, string $reason, User $by): void
    {
        if ($previous === $student->status) {
            return;
        }

        StudentStatusHistory::create([
            'student_id' => $student->id,
            'previous_status' => $previous,
            'new_status' => $student->status,
            'reason' => $reason,
            'changed_by' => $by->id,
        ]);
    }

    private function activity(Student $student, string $kind, User $by): void
    {
        [$action, $description] = self::LOG[$kind];

        StudentActivityLog::create(['student_id' => $student->id, 'user_id' => $by->id, 'action' => $action, 'description' => $description]);
    }

    /** @param Options $options */
    private function date(array $options): string
    {
        return $options['date'] ?? $this->today();
    }

    private function today(): string
    {
        return $this->context->today()->toDateString();
    }
}
