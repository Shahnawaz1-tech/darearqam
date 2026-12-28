<?php

namespace App\Services\Attendance;

use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\MadrasaClass;
use App\Models\StaffAttendanceHistory;
use App\Models\Student;
use App\Models\StudentAttendanceHistory;
use App\Models\StudentSection;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The numbers of the dashboard, counted from the records each time.
 *
 * @phpstan-import-type Filters from AttendanceQuery
 * @phpstan-import-type DaySession from AttendanceSettings
 *
 * @phpstan-type Counts array{people: int, expected: int, marked: int, unmarked: int, present: int, absent: int, late: int, half_day: int, leave: int, excused: int, percentage: float|null}
 */
class AttendanceFigures
{
    private const LIST = 10;

    public function __construct(
        private readonly AttendanceQuery $query,
        private readonly AttendanceSettings $settings,
        private readonly AlertSettings $alerts,
        private readonly SessionClock $clock,
        private readonly Submissions $submissions,
        private readonly StudentAccess $access,
    ) {}

    /**
     * One day: students, their classes and sections.
     *
     * @param  Filters  $filters  "from" and "to" are the day.
     * @return array{students: Counts, classes: list<array<string, mixed>>, sections: list<array<string, mixed>>}
     */
    public function day(User $user, array $filters): array
    {
        $sessions = $this->sessionsOf($filters);
        $dayOff = $this->clock->dayOff($filters['to'], $this->access->branchLimit($user) ?? ($filters['branch'] === '' ? null : (int) $filters['branch'])) !== null;
        // Only students who are active now, so that marked and expected are about the same people.
        $people = $this->query->students($user, $filters)->toBase()->groupBy('students.class_id', 'students.section_id')
            ->selectRaw('students.class_id, students.section_id, COUNT(*) as total')->get();
        $records = $this->query->records($user, $filters)->where('students.status', 'active')->whereIn('attendances.session', $this->keys($sessions, $filters))
            ->toBase()->groupBy('students.class_id', 'students.section_id', 'attendances.status')
            ->selectRaw('students.class_id, students.section_id, attendances.status, COUNT(*) as total, SUM(CASE WHEN attendances.session = ? THEN 1 ELSE 0 END) as whole_days', [AttendanceSettings::LEGACY])->get();
        $classes = $this->query->classes($user, $filters)->keyBy('id');
        $sectionNames = StudentSection::query()->whereIn('class_id', $classes->keys())->pluck('name', 'id');

        $rows = [];
        foreach ($people as $place) {
            $takesPart = count(array_filter($sessions, fn (?array $session): bool => $session === null || AttendanceSettings::takesPart($session, (int) $place->class_id, (int) $place->section_id)));
            $rows[$place->class_id.':'.$place->section_id] = ['class_id' => (int) $place->class_id, 'section_id' => $place->section_id === null ? null : (int) $place->section_id,
                'people' => (int) $place->total, 'sessions' => $takesPart, 'expected' => $dayOff ? 0 : (int) $place->total * $takesPart, 'counts' => []];
        }
        foreach ($records as $record) {
            $key = $record->class_id.':'.$record->section_id;
            if (isset($rows[$key])) {
                $rows[$key]['counts'][$record->status] = (int) $record->total;
                // One record from before there were sessions stands for the whole day.
                $rows[$key]['expected'] = max(0, $rows[$key]['expected'] - (int) $record->whole_days * max(0, $rows[$key]['sessions'] - 1));
            }
        }
        $sum = fn (Collection $some): array => $this->counts($some->pluck('counts')->reduce(function (array $all, array $one): array {
            foreach ($one as $status => $total) {
                $all[$status] = ($all[$status] ?? 0) + $total;
            }

            return $all;
        }, []), (int) $some->sum('people'), (int) $some->sum('expected'));
        $places = collect(array_values($rows));

        return [
            'students' => $sum($places),
            'classes' => array_values($classes->filter(fn (MadrasaClass $class): bool => $places->contains('class_id', $class->id))->map(fn (MadrasaClass $class): array => [
                'id' => $class->id, 'name' => $class->name, ...$sum($places->where('class_id', $class->id)),
            ])->all()),
            'sections' => array_values($places->whereNotNull('section_id')->map(fn (array $place): array => [
                'id' => $place['section_id'], 'class_id' => $place['class_id'], 'name' => $sectionNames[$place['section_id']] ?? '',
                'class' => $classes->get($place['class_id'])?->name, ...$sum(collect([$place])),
            ])->sortBy([['class', 'asc'], ['name', 'asc']])->all()),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array{teachers: Counts, staff: Counts}
     */
    public function staffDay(User $user, array $filters): array
    {
        $sessions = $this->sessionsOf($filters);
        $keys = $this->keys($sessions, $filters);
        $dayOff = $this->clock->dayOff($filters['to'], $this->access->branchLimit($user)) !== null;
        $of = function (string $role) use ($user, $filters, $sessions, $keys, $dayOff): array {
            $people = $this->query->staff($user, $filters, $role)->count();
            $counts = $this->query->staffRecords($user, $filters, $role)->whereIn('staff_attendances.session', $keys)->toBase()
                ->groupBy('staff_attendances.status')->selectRaw('staff_attendances.status, COUNT(*) as total')->pluck('total', 'status');

            return $this->counts($counts->all(), $people, $dayOff ? 0 : $people * count($sessions));
        };

        return ['teachers' => $of('staff'), 'staff' => $of('member')];
    }

    /**
     * Registers of one session, and the same by teacher.
     *
     * @param  Filters  $filters
     * @return array{session: string, places: list<array<string, mixed>>, teachers: list<array<string, mixed>>, missing: int}
     */
    public function registers(User $user, array $filters): array
    {
        $session = $filters['session'] !== 'all' ? $filters['session'] : ($this->clock->current()['key'] ?? AttendanceSettings::LEGACY);
        $branchId = $this->access->branchLimit($user) ?? ($filters['branch'] === '' ? null : (int) $filters['branch']);
        $places = $this->submissions->board($this->query->classes($user, $filters), $filters['to'], $session, $filters['section'] === '' ? null : (int) $filters['section'], $branchId, app(ClassAccess::class)->sectionLimits($user));
        $missing = fn (array $place): bool => in_array($place['state'], ['none', 'partial'], true);

        $assignments = AttendanceQuery::assignments()->whereIn('class_id', array_column($places, 'class_id'))->unique()
            ->when($filters['teacher'] !== '', fn (Collection $rows) => $rows->where('teacher_id', (int) $filters['teacher']));
        $names = User::query()->whereIn('id', $assignments->pluck('teacher_id'))->pluck('name', 'id');
        $teachers = $assignments->groupBy('teacher_id')->map(function (Collection $own, int $teacherId) use ($places, $names, $missing): array {
            $mine = array_filter($places, fn (array $place): bool => $own->contains('class_id', $place['class_id']));

            return [
                'id' => $teacherId, 'name' => $names[$teacherId] ?? '', 'registers' => count($mine), 'missing' => count(array_filter($mine, $missing)),
                'students' => array_sum(array_column($mine, 'students')), 'marked' => array_sum(array_column($mine, 'marked')),
            ];
        })->filter(fn (array $teacher): bool => $teacher['name'] !== '')->sortBy([['missing', 'desc'], ['name', 'asc']])->values()->all();

        return ['session' => $session, 'places' => $places, 'teachers' => array_values($teachers), 'missing' => count(array_filter($places, $missing))];
    }

    /**
     * Percent of a period.
     *
     * @param  Filters  $filters
     */
    public function rate(User $user, array $filters): ?float
    {
        return Rate::here($this->query->records($user, $filters)->toBase()->groupBy('attendances.status')
            ->selectRaw('attendances.status, COUNT(*) as total')->pluck('total', 'status')->all());
    }

    /**
     * One row per day, or per month, that has records.
     *
     * @param  Filters  $filters
     * @param  'day'|'month'  $by
     * @return list<array<string, mixed>>
     */
    public function trend(User $user, array $filters, string $by = 'day'): array
    {
        $length = $by === 'day' ? 10 : 7;

        return array_values($this->query->records($user, $filters)->toBase()
            ->selectRaw("SUBSTR(attendances.date, 1, {$length}) as period, attendances.status, COUNT(*) as total")
            ->groupByRaw("SUBSTR(attendances.date, 1, {$length}), attendances.status")->get()->groupBy('period')->sortKeys()
            ->map(fn (Collection $rows, string $period): array => ['period' => $period, ...$this->counts($rows->pluck('total', 'status')->all())])->all());
    }

    /**
     * Students who need attention, by the limits the madrasa entered.
     *
     * @param  Filters  $filters
     * @return array{days: int, limits: array{absent: int, late: int, consecutive: int, low: int|null}, absent: list<array<string, mixed>>, late: list<array<string, mixed>>, consecutive: list<array<string, mixed>>, low: list<array<string, mixed>>}
     */
    public function attention(User $user, array $filters): array
    {
        $rules = $this->alerts->all();
        $from = CarbonImmutable::parse($filters['to'])->subDays($rules['lookback_days'] - 1)->toDateString();
        $counts = $this->query->records($user, [...$filters, 'from' => $from])->where('students.status', 'active')->toBase()
            ->groupBy('attendances.student_id', 'attendances.status')->selectRaw('attendances.student_id, attendances.status, COUNT(*) as total')
            ->get()->groupBy('student_id')->map(fn (Collection $rows): array => $rows->pluck('total', 'status')->map(fn (mixed $value): int => (int) $value)->all());

        $most = fn (string $status, int $limit): Collection => $counts->map(fn (array $own): int => $own[$status] ?? 0)->filter(fn (int $total): bool => $total >= $limit)->sortDesc()->take(self::LIST);
        $absent = $most('absent', $rules['absent_threshold']);
        $late = $most('late', $rules['late_threshold']);
        $candidates = $counts->filter(fn (array $own): bool => ($own['absent'] ?? 0) > 0)->keys()->map(fn (mixed $value): int => (int) $value)->values()->all();
        $streaks = collect(Streaks::open($candidates, $filters['to']))->filter(fn (array $streak): bool => $streak['days'] >= $rules['consecutive_threshold'])->sortByDesc('days')->take(self::LIST);
        $low = $rules['low_percent'] === null ? collect() : $counts->filter(fn (array $own): bool => array_sum($own) >= $rules['low_min_sessions'])
            ->map(fn (array $own): ?float => Rate::here($own))->filter(fn (?float $rate): bool => $rate !== null && $rate < $rules['low_percent'])->sort()->take(self::LIST);

        $students = Student::query()->whereKey([...$absent->keys(), ...$late->keys(), ...$streaks->keys(), ...$low->keys()])->with(['class:id,name,tenant_id', 'section:id,name,tenant_id'])->get()->keyBy('id');
        $named = fn (Collection $list, string $key, \Closure $value): array => array_values($list->map(fn (mixed $item, int $id): ?array => ($student = $students->get($id)) === null ? null : [
            'id' => $id, 'name' => $student->name, 'place' => implode(' · ', array_filter([$student->class?->name, $student->section?->name])), $key => $value($item),
        ])->filter()->all());

        return [
            'days' => $rules['lookback_days'],
            'limits' => ['absent' => $rules['absent_threshold'], 'late' => $rules['late_threshold'], 'consecutive' => $rules['consecutive_threshold'], 'low' => $rules['low_percent']],
            'absent' => $named($absent, 'value', fn (int $total): int => $total),
            'late' => $named($late, 'value', fn (int $total): int => $total),
            'consecutive' => $named($streaks, 'value', fn (array $streak): int => $streak['days']),
            'low' => $named($low, 'value', fn (float $rate): float => $rate),
        ];
    }

    /**
     * What was changed last, students and staff together.
     *
     * @param  Filters  $filters
     * @return list<array<string, mixed>>
     */
    public function recent(User $user, array $filters): array
    {
        $names = $this->settings->names();
        $row = fn (StudentAttendanceHistory|StaffAttendanceHistory $history, string $kind, ?string $name): array => [
            'key' => $kind.$history->id, 'kind' => $kind, 'name' => $name, 'date' => $history->date->toDateString(), 'session' => $names[$history->session] ?? $history->session,
            'from' => $history->previous_status, 'to' => $history->new_status, 'source' => $history->source, 'by' => $history->changedBy?->name, 'at' => $history->created_at?->toIso8601String(),
        ];
        $students = StudentAttendanceHistory::query()->whereIn('student_id', $this->query->students($user, $filters)->select('students.id'))
            ->with(['student:id,name,tenant_id', 'changedBy:id,name'])->orderByDesc('id')->limit(self::LIST)->get()->toBase()
            ->map(fn (StudentAttendanceHistory $history): array => $row($history, 'student', $history->student?->name));
        $staff = ! $this->query->seesStaff($user) ? collect() : StaffAttendanceHistory::query()->whereIn('user_id', $this->query->staff($user, $filters)->pluck('users.id'))
            ->with(['user:id,name', 'changedBy:id,name'])->orderByDesc('id')->limit(self::LIST)->get()->toBase()
            ->map(fn (StaffAttendanceHistory $history): array => $row($history, 'staff', $history->user?->name));

        return array_values($students->concat($staff)->sortByDesc('at')->take(self::LIST)->all());
    }

    /** @return array{leave: int, staff_leave: int|null, corrections: int} What waits for an answer, of one branch if asked. */
    public function waiting(User $user, bool $isOffice, ?int $branchId = null): array
    {
        $students = $this->access->scopeStudents($user)->when($branchId !== null, fn ($query) => $query->where('students.branch_id', $branchId))->select('students.id');
        $staff = $this->query->seesStaff($user) ? $this->query->staff($user, [...AttendanceQuery::NO_FILTERS, 'branch' => (string) $branchId])->pluck('users.id') : null;

        return [
            'leave' => LeaveRequest::query()->where('status', 'pending')->whereIn('student_id', $students)->count(),
            'staff_leave' => $staff === null ? null : LeaveRequest::query()->where('status', 'pending')->whereIn('user_id', $staff)->count(),
            'corrections' => AttendanceCorrection::query()->where('status', 'pending')
                ->where(fn ($query) => $isOffice ? $query->whereIn('student_id', $students)->orWhereIn('user_id', $staff ?? []) : $query->where('requested_by', $user->id))->count(),
        ];
    }

    /**
     * The sessions a day is judged by. Without a choice, those that have begun:
     * nobody is missing from the evening while it is morning.
     *
     * @param  Filters  $filters
     * @return array<string, DaySession|null> Null for a session that is not known any more.
     */
    private function sessionsOf(array $filters): array
    {
        if ($filters['session'] !== 'all') {
            return [$filters['session'] => $this->settings->session($filters['session'])];
        }
        $all = $this->settings->sessions();
        $now = $filters['to'] === $this->clock->today() ? $this->clock->current() : null;
        $begun = $now === null ? count($all) : (int) array_search($now['key'], array_column($all, 'key'), true) + 1;

        return array_column(array_slice($all, 0, $begun), null, 'key');
    }

    /**
     * Records from before there were sessions still count on their day.
     *
     * @param  array<string, DaySession|null>  $sessions
     * @param  Filters  $filters
     * @return list<string>
     */
    private function keys(array $sessions, array $filters): array
    {
        return [...array_keys($sessions), ...($filters['session'] === 'all' ? [AttendanceSettings::LEGACY] : [])];
    }

    /**
     * @param  array<string, int|string|null>  $counts
     * @return Counts
     */
    private function counts(array $counts, int $people = 0, int $expected = 0): array
    {
        $of = fn (string $status): int => (int) ($counts[$status] ?? 0);
        $marked = array_sum(array_map(intval(...), $counts));

        return [
            'people' => $people, 'expected' => $expected, 'marked' => $marked, 'unmarked' => max(0, $expected - $marked),
            'present' => $of('present'), 'absent' => $of('absent'), 'late' => $of('late'), 'half_day' => $of('half_day'), 'leave' => $of('leave'), 'excused' => $of('excused'),
            'percentage' => Rate::here($counts),
        ];
    }
}
