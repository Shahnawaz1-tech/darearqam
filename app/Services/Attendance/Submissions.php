<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\AttendanceSubmission;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\StudentAccess;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Handing in a register, and which registers of a day are still missing.
 *
 * @phpstan-type Place array{class_id: int, class: string, section_id: int|null, section: string|null, students: int, marked: int, counts: array<string, int>, state: string, by: string|null, at: string|null, is_late: bool, is_overdue: bool, reminders: int, reminded_at: string|null}
 */
class Submissions
{
    public function __construct(
        private readonly AttendanceSettings $settings,
        private readonly SessionClock $clock,
        private readonly AttendanceService $attendance,
        private readonly StudentAccess $access,
        private readonly ApprovedLeave $leave,
    ) {}

    /** Students nobody marked become absent only if the madrasa chose that and the person agreed just now. */
    public function submit(Tenant $tenant, User $user, MadrasaClass $class, ?int $sectionId, string $date, string $session, bool $confirmed): AttendanceSubmission
    {
        return DB::transaction(function () use ($tenant, $user, $class, $sectionId, $date, $session, $confirmed): AttendanceSubmission {
            $students = $this->access->scopeStudents($user)->where('students.status', 'active')->where('students.class_id', $class->id)
                ->when($sectionId !== null, fn ($query) => $query->where('students.section_id', $sectionId))
                ->get(['students.id', 'students.class_id', 'students.section_id']);
            if ($students->isEmpty()) {
                throw ValidationException::withMessages(['class_id' => __('There are no active students here.')]);
            }
            $marked = Days::between(Attendance::query(), 'date', $date, $date)->where('session', $session)
                ->whereIn('student_id', $students->modelKeys())->distinct()->pluck('student_id');
            $open = $students->reject(fn (Student $student): bool => $marked->contains($student->id));
            $away = $this->leave->ofStudents(array_values(array_map(intval(...), $open->modelKeys())), $date);
            if ($away !== []) {
                // The office already said that they are away. The writer turns this into leave.
                $this->attendance->saveStudentAttendance($tenant, $date, $session, array_values($open->only(array_keys($away))->map(fn (Student $student): array => [
                    'student_id' => $student->id, 'class_id' => $class->id, 'section_id' => $student->section_id, 'status' => 'absent',
                ])->all()), $user->id, ['source' => 'submission', 'reason' => (string) __('Approved leave')]);
                $marked = $marked->concat(array_keys($away));
                $open = $open->except(array_keys($away));
            }
            $rule = $this->settings->all()['unmarked'];

            if ($open->isNotEmpty() && $rule === 'block') {
                throw ValidationException::withMessages(['submit' => __(':count students are not marked yet. Mark everyone before handing in the register.', ['count' => $open->count()])]);
            }
            if ($open->isNotEmpty() && $rule === 'absent') {
                if (! $confirmed) {
                    throw ValidationException::withMessages(['submit' => __(':count students are not marked. Confirm that they are absent.', ['count' => $open->count()])]);
                }
                $this->attendance->saveStudentAttendance($tenant, $date, $session, array_values($open->map(fn (Student $student): array => [
                    'student_id' => $student->id, 'class_id' => $class->id, 'section_id' => $student->section_id, 'status' => 'absent',
                ])->all()), $user->id, ['source' => 'submission', 'reason' => (string) __('Not marked when the register was handed in')]);
                $marked = $students->toBase()->pluck('id');
            }

            $submission = Days::between(AttendanceSubmission::query(), 'date', $date, $date)->where('class_id', $class->id)
                ->where('section_key', $sectionId ?? 0)->where('session', $session)->lockForUpdate()->first();
            $counts = ['students' => $students->count(), 'marked' => $marked->count()];
            if ($submission !== null) {
                // Who handed it in, and when, stays. Later changes are in the history.
                $submission->update($counts);

                return $submission;
            }

            $submission = AttendanceSubmission::query()->create([
                ...$counts, 'class_id' => $class->id, 'section_key' => $sectionId ?? 0, 'date' => $date, 'session' => $session,
                'is_late' => $this->clock->isOverdue($date, $session), 'submitted_by' => $user->id, 'submitted_at' => now(),
            ]);
            DB::afterCommit(fn () => app(Reminders::class)->submitted($tenant, $submission, $user));

            return $submission;
        });
    }

    /**
     * Every class, or each of its sections, with the state of its register.
     *
     * @param  Collection<int, MadrasaClass>  $classes
     * @param  int|null  $branchId  Only students of this branch.
     * @param  array<int, list<int>>  $only  Classes of which the reader has some sections only.
     * @return list<Place>
     */
    public function board(Collection $classes, string $date, string $session, ?int $sectionId = null, ?int $branchId = null, array $only = []): array
    {
        return $this->boards($classes, $date, [$session], $sectionId, $branchId, $only)[$session];
    }

    /**
     * One session in full, with the state of each class in the others, and how
     * far every session of the day is.
     *
     * @param  Collection<int, MadrasaClass>  $classes
     * @param  list<string>  $sessions
     * @param  array<int, list<int>>  $only
     * @return array{board: list<array<string, mixed>>, day: list<array{key: string, counts: object, percentage: float|null, places: int, open: int, students: int, marked: int}>}
     */
    public function day(Collection $classes, string $date, string $session, array $sessions, ?int $sectionId = null, ?int $branchId = null, array $only = []): array
    {
        $boards = $this->boards($classes, $date, array_values(array_unique([...$sessions, $session])), $sectionId, $branchId, $only);
        $states = [];
        $day = [];
        foreach ($boards as $key => $places) {
            foreach ($places as $place) {
                $states[$place['class_id'].':'.$place['section_id']][] = ['key' => $key, 'state' => $place['state']];
            }
            $counts = [];
            foreach (array_column($places, 'counts') as $one) {
                foreach ($one as $status => $count) {
                    $counts[$status] = ($counts[$status] ?? 0) + $count;
                }
            }
            $day[] = [
                'key' => $key, 'counts' => (object) $counts, 'percentage' => Rate::here($counts), 'places' => count($places),
                'open' => count(array_filter($places, fn (array $place): bool => in_array($place['state'], ['none', 'partial'], true))),
                'students' => array_sum(array_column($places, 'students')), 'marked' => array_sum(array_column($places, 'marked')),
            ];
        }

        return [
            'board' => array_map(fn (array $place): array => [...$place, 'counts' => (object) $place['counts'], 'sessions' => $states[$place['class_id'].':'.$place['section_id']]], $boards[$session]),
            'day' => $day,
        ];
    }

    /**
     * @param  Collection<int, MadrasaClass>  $classes
     * @param  list<string>  $sessions
     * @param  array<int, list<int>>  $only
     * @return array<string, list<Place>>
     */
    private function boards(Collection $classes, string $date, array $sessions, ?int $sectionId, ?int $branchId, array $only): array
    {
        $students = Student::query()->where('students.status', 'active')->whereIn('students.class_id', $classes->pluck('id'))
            ->when($sectionId !== null, fn ($query) => $query->where('students.section_id', $sectionId))
            ->when($branchId !== null, fn ($query) => $query->where('students.branch_id', $branchId));
        $rows = (clone $students)->leftJoin('student_sections', 'student_sections.id', '=', 'students.section_id')
            ->toBase()->selectRaw('students.class_id, students.section_id, student_sections.name as section, COUNT(*) as students')
            ->groupBy('students.class_id', 'students.section_id', 'student_sections.name')->orderBy('student_sections.name')->get()
            ->filter(fn (stdClass $row): bool => ! isset($only[(int) $row->class_id]) || in_array((int) $row->section_id, $only[(int) $row->class_id], true));
        $place = fn (stdClass $row): string => $row->session.':'.$row->class_id.':'.$row->section_id;
        $marks = $students->join('attendances', function (JoinClause $join) use ($date, $sessions): void {
            $join->on('attendances.student_id', '=', 'students.id')->whereIn('attendances.session', $sessions);
            Days::between($join, 'attendances.date', $date, $date);
        });
        $marked = (clone $marks)->toBase()->selectRaw('attendances.session, students.class_id, students.section_id, COUNT(DISTINCT students.id) as marked')
            ->groupBy('attendances.session', 'students.class_id', 'students.section_id')->get()->keyBy($place);
        $counts = $marks->toBase()->selectRaw('attendances.session, students.class_id, students.section_id, attendances.status, COUNT(DISTINCT students.id) as total')
            ->groupBy('attendances.session', 'students.class_id', 'students.section_id', 'attendances.status')->get()->groupBy($place);
        $submitted = Days::between(AttendanceSubmission::query(), 'date', $date, $date)->whereIn('session', $sessions)
            ->whereIn('class_id', $classes->pluck('id'))->with('submitter:id,name')->get()
            ->keyBy(fn (AttendanceSubmission $submission): string => $submission->session.':'.$submission->class_id.':'.$submission->section_key);

        $requests = Days::between(AttendanceRequest::query(), 'date', $date, $date)->whereIn('session', $sessions)->whereIn('class_id', $classes->pluck('id'))->get()
            ->keyBy(fn (AttendanceRequest $request): string => $request->session.':'.$request->class_id.':'.$request->section_key);
        $today = $this->clock->today();

        $boards = [];
        foreach ($sessions as $session) {
            $boards[$session] = [];
            $isMissing = $date === $today && $this->clock->isMissing($date, $session);
            foreach ($classes as $class) {
                foreach ($rows->where('class_id', $class->id) as $row) {
                    if (! $this->takesPart($class->id, (int) $row->section_id, $session)) {
                        continue;
                    }
                    $key = $session.':'.$class->id.':'.$row->section_id;
                    $submission = $submitted->get($session.':'.$class->id.':0') ?? $submitted->get($session.':'.$class->id.':'.(int) $row->section_id);
                    $done = (int) ($marked->get($key)->marked ?? 0);
                    $request = $requests->get($session.':'.$class->id.':'.(int) $row->section_id);
                    $boards[$session][] = [
                        'class_id' => $class->id, 'class' => $class->name,
                        'section_id' => $row->section_id === null ? null : (int) $row->section_id, 'section' => $row->section,
                        'students' => (int) $row->students, 'marked' => $done,
                        'counts' => ($counts->get($key) ?? collect())->mapWithKeys(fn (stdClass $one): array => [(string) $one->status => (int) $one->total])->all(),
                        'state' => match (true) {
                            $submission !== null => 'submitted',
                            $done === 0 => 'none',
                            $done < (int) $row->students => 'partial',
                            default => 'marked',
                        },
                        'by' => $submission?->submitter?->name, 'at' => $submission?->submitted_at->toIso8601String(), 'is_late' => (bool) $submission?->is_late,
                        'is_overdue' => $submission === null && $done < (int) $row->students && ($isMissing || $request?->overdue_at !== null),
                        'reminders' => $request->reminders ?? 0, 'reminded_at' => $request?->last_reminded_at?->toIso8601String(),
                    ];
                }
            }
        }

        return $boards;
    }

    private function takesPart(int $classId, int $sectionId, string $session): bool
    {
        $hours = $this->settings->session($session);

        return $hours === null || AttendanceSettings::takesPart($hours, $classId, $sectionId);
    }
}
