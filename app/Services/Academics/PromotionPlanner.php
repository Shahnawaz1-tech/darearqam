<?php

namespace App\Services\Academics;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentExamSummary;
use App\Models\StudentPlacement;
use App\Models\StudentSection;
use App\Models\User;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The end of a session for one class: who goes up, who repeats, who has
 * finished and who left. The office decides about every student, sees the plan,
 * and only then is anything changed.
 *
 * @phpstan-type Place array{class_id: int|null, section_id: int|null}
 * @phpstan-type Plan array{tenant_id: int, from_session_id: int, from_class_id: int, to_session_id: int|null, outcomes: array<int, string>, promote: Place, repeat: Place, date: string, reason: string|null, override: bool}
 */
class PromotionPlanner
{
    /** In the order they are carried out: seats become free before others need them. */
    public const OUTCOMES = ['complete', 'withdraw', 'promote', 'repeat'];

    private const KINDS = ['promote' => 'promoted', 'repeat' => 'repeated', 'complete' => 'completed', 'withdraw' => 'withdrawn'];

    public function __construct(
        private readonly StudentPlacements $placements,
        private readonly SessionLifecycle $lifecycle,
        private readonly StudentAccess $access,
        private readonly AcademicLog $log,
    ) {}

    /**
     * Everyone with an open place in the class.
     *
     * @return Collection<int, array{id: int, name: string, father: string|null, number: string|null, section: string|null, since: string, can: bool, result: array{exam: string, percentage: float, passed: bool}|null}>
     */
    public function candidates(User $user, AcademicSession $session, int $classId, ?int $sectionId): Collection
    {
        $places = $this->places($user, $session, $classId)
            ->when($sectionId !== null, fn (Builder $query) => $query->where('student_enrollments.section_id', $sectionId))
            ->with(['student', 'section:id,name'])->get();
        $results = $this->results($places->pluck('student_id')->all(), $classId);

        return $places->map(function (StudentEnrollment $place) use ($results): array {
            $summary = $results->get($place->student_id);

            return [
                'id' => $place->student_id,
                'name' => (string) $place->student?->name,
                'father' => $place->student?->father_name,
                'number' => $place->student?->roll_number,
                'section' => $place->section?->name,
                'since' => $place->started_at->toDateString(),
                // Suspended and inactive students are settled on their own page first.
                'can' => $place->student?->status === 'active',
                'result' => $summary === null ? null : [
                    'exam' => (string) $summary->exam?->getAttribute('name'),
                    'percentage' => (float) $summary->getAttribute('percentage'),
                    'passed' => (bool) $summary->getAttribute('passed'),
                ],
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->toBase();
    }

    /**
     * Refuses a plan that cannot be carried out, and says what it would do.
     *
     * @param  Plan  $plan
     * @return array{students: list<array{id: int, name: string, number: string|null, from: string|null, outcome: string, to: string|null}>, totals: array<string, int>, seats: list<array{place: string, capacity: int, now: int, after: int}>}
     */
    public function review(User $user, array $plan): array
    {
        [$from, $to] = $this->sessions($plan);
        $students = $this->students($user, $plan, $from);

        $wanted = collect($plan['outcomes'])->countBy();
        foreach (['promote', 'repeat'] as $outcome) {
            if (! $wanted->has($outcome)) {
                continue;
            }
            $classId = $plan[$outcome]['class_id'];
            if ($to === null || $classId === null) {
                throw ValidationException::withMessages([
                    $to === null ? 'to_session_id' : "{$outcome}.class_id" => $to === null ? __('Choose the session the students go to.') : __('Choose the class the students go to.'),
                ]);
            }
            if ($outcome === 'repeat' && $to->is($from)) {
                throw ValidationException::withMessages(['to_session_id' => __('Students who repeat need a place in another session.')]);
            }
            foreach ($students->filter(fn (Student $student): bool => $plan['outcomes'][$student->id] === $outcome) as $student) {
                $this->checkOne($student, $to, $outcome, $plan[$outcome], $user);
            }
        }
        $seats = $this->seats($plan, $students);
        if (! $plan['override']) {
            foreach ($seats as $seat) {
                if ($seat['after'] > $seat['capacity']) {
                    throw ValidationException::withMessages(['capacity' => __(':place has :capacity seats, but would have :after students.', $seat)]);
                }
            }
        }

        $names = $this->names($plan);
        $rows = $students->map(fn (Student $student): array => [
            'id' => $student->id,
            'name' => $student->name,
            'number' => $student->roll_number,
            'from' => $student->section?->name,
            'outcome' => $plan['outcomes'][$student->id],
            'to' => $names[$plan['outcomes'][$student->id]] ?? null,
        ]);

        return [
            'students' => array_values($rows->sortBy([fn (array $a, array $b): int => array_search($a['outcome'], self::OUTCOMES, true) <=> array_search($b['outcome'], self::OUTCOMES, true), ['name', 'asc']])->all()),
            'totals' => array_replace(array_fill_keys(self::OUTCOMES, 0), $wanted->all()),
            'seats' => $seats,
        ];
    }

    /**
     * Carries the plan out: everything, or nothing.
     *
     * @param  Plan  $plan
     */
    public function carryOut(User $user, array $plan, string $batch): void
    {
        DB::transaction(function () use ($user, $plan, $batch): void {
            // Two clicks at once wait here for each other.
            $this->lifecycle->lock();
            if (StudentPlacement::query()->where('batch_id', $batch)->exists()) {
                return;
            }
            $review = $this->review($user, $plan);
            [$from, $to] = $this->sessions($plan);
            $students = $this->students($user, $plan, $from)->keyBy('id');

            $options = ['date' => $plan['date'], 'reason' => $plan['reason'], 'override' => $plan['override'], 'batch' => $batch];
            foreach (self::OUTCOMES as $outcome) {
                foreach (array_keys($plan['outcomes'], $outcome, true) as $studentId) {
                    $student = $students->get($studentId) ?? abort(404);
                    match ($outcome) {
                        'complete' => $this->placements->leave($student, 'completed', $user, $options),
                        'withdraw' => $this->placements->leave($student, 'withdrawn', $user, $options),
                        'promote', 'repeat' => $this->placements->place(
                            $student, $to ?? abort(422), (int) $plan[$outcome]['class_id'], $plan[$outcome]['section_id'],
                            $outcome === 'promote' ? 'promoted' : 'repeated', $user, $options,
                        ),
                    };
                }
            }

            $class = MadrasaClass::query()->findOrFail($plan['from_class_id']);
            $this->log->students('promotion', "{$class->name} · {$from->name}", $class->branch_id, $user, [
                'batch' => $batch, 'to' => $to?->name, ...$review['totals'],
            ]);
        });
    }

    public static function kind(string $outcome): string
    {
        return self::KINDS[$outcome];
    }

    /** @return Builder<StudentEnrollment> */
    private function places(User $user, AcademicSession $session, int $classId): Builder
    {
        return $this->lifecycle->openPlaces($session)->where('student_enrollments.class_id', $classId)
            ->whereIn('student_enrollments.student_id', $this->access->scopeStudents($user)->select('students.id'));
    }

    /**
     * @param  Plan  $plan
     * @return array{0: AcademicSession, 1: AcademicSession|null}
     */
    private function sessions(array $plan): array
    {
        $from = AcademicSession::query()->findOrFail($plan['from_session_id']);
        $to = $plan['to_session_id'] === null ? null : AcademicSession::query()->active()->whereNull('closed_at')->find($plan['to_session_id']);
        if ($plan['to_session_id'] !== null && $to === null) {
            throw ValidationException::withMessages(['to_session_id' => __('Choose an active session.')]);
        }

        return [$from, $to];
    }

    /**
     * The students of the plan. All of them must still be in the class.
     *
     * @param  Plan  $plan
     * @return Collection<int, Student>
     */
    private function students(User $user, array $plan, AcademicSession $from): Collection
    {
        $ids = array_keys($plan['outcomes']);
        $students = Student::query()->whereKey($ids)->where('status', 'active')->with('section:id,name')
            ->whereIn('id', $this->places($user, $from, $plan['from_class_id'])->select('student_id'))->orderBy('name')->get();
        if ($ids === [] || $students->count() !== count($ids)) {
            throw ValidationException::withMessages(['outcomes' => __('Some of these students are not in this class any more. Load the page again.')]);
        }
        $students->each(fn (Student $student) => Gate::forUser($user)->authorize('manageAcademic', $student));

        return $students->toBase();
    }

    /** @param Place $place */
    private function checkOne(Student $student, AcademicSession $to, string $outcome, array $place, User $user): void
    {
        $classId = (int) $place['class_id'];
        try {
            $this->placements->check($student, $to, $classId, $place['section_id'], $user);
        } catch (ValidationException $exception) {
            // The form has two classes, so the message must stand at the right one.
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[in_array($field, ['class_id', 'section_id'], true) ? "{$outcome}.{$field}" : ($field === 'academic_session_id' ? "{$outcome}.class_id" : $field)] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        if ($this->placements->inSession($student, $to)->where('class_id', $classId)->exists()) {
            throw ValidationException::withMessages(['outcomes' => __(':name already has a place in the chosen class and session.', ['name' => $student->name])]);
        }
    }

    /**
     * Seats of the classes and sections the plan fills.
     *
     * @param  Plan  $plan
     * @param  Collection<int, Student>  $students
     * @return list<array{place: string, capacity: int, now: int, after: int}>
     */
    private function seats(array $plan, Collection $students): array
    {
        $incoming = ['class' => [], 'section' => []];
        foreach (['promote', 'repeat'] as $outcome) {
            $count = count(array_keys($plan['outcomes'], $outcome, true));
            foreach (['class', 'section'] as $what) {
                $id = $plan[$outcome]["{$what}_id"];
                if ($count > 0 && $id !== null) {
                    $incoming[$what][$id] = ($incoming[$what][$id] ?? 0) + $count;
                }
            }
        }

        $seat = function (string $what, int $id, string $name, ?int $capacity) use ($incoming, $students): array {
            $now = Student::query()->where("{$what}_id", $id)->where('status', 'active')->count();
            // Students of the plan who sit there now get up first.
            $rising = $students->where("{$what}_id", $id)->count();

            return ['place' => $name, 'capacity' => (int) $capacity, 'now' => $now, 'after' => $now - $rising + $incoming[$what][$id]];
        };

        return [
            ...array_values(MadrasaClass::query()->whereKey(array_keys($incoming['class']))->whereNotNull('capacity')->get()
                ->map(fn (MadrasaClass $class): array => $seat('class', $class->id, $class->name, $class->capacity))->all()),
            ...array_values(StudentSection::query()->whereKey(array_keys($incoming['section']))->whereNotNull('capacity')->with('class:id,name')->get()
                ->map(fn (StudentSection $section): array => $seat('section', $section->id, "{$section->class?->name} · {$section->name}", $section->capacity))->all()),
        ];
    }

    /**
     * @param  Plan  $plan
     * @return array<string, string> Where each outcome leads.
     */
    private function names(array $plan): array
    {
        $names = [];
        foreach (['promote', 'repeat'] as $outcome) {
            $class = $plan[$outcome]['class_id'] === null ? null : MadrasaClass::query()->find($plan[$outcome]['class_id']);
            $section = $plan[$outcome]['section_id'] === null ? null : StudentSection::query()->find($plan[$outcome]['section_id']);
            if ($class !== null) {
                $names[$outcome] = $class->name.($section === null ? '' : " · {$section->name}");
            }
        }

        return $names;
    }

    /**
     * The last published result of each student in the class.
     *
     * @param  array<int, int>  $studentIds
     * @return Collection<int, StudentExamSummary>
     */
    private function results(array $studentIds, int $classId): Collection
    {
        return StudentExamSummary::query()->whereIn('student_id', $studentIds)
            // With a mark still missing nobody has passed or failed yet.
            ->whereNull('missing_subjects')
            ->whereHas('exam', fn (Builder $exam) => $exam->where('is_published', true)->where('class_id', $classId))
            ->with('exam')->orderBy('id')->get()->keyBy('student_id')->toBase();
    }
}
