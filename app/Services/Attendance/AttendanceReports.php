<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\FeePrinter;
use App\Services\Syllabus\TeachingCalendar;
use App\Support\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * The reports of the module. Each is a list of columns and rows, so the page,
 * the spreadsheet and the printed sheet always agree.
 *
 * @phpstan-import-type Filters from AttendanceQuery
 *
 * @phpstan-type Column array{label: string, type: 'text'|'number'|'percent'|'date'}
 * @phpstan-type Report array{columns: list<Column>, rows: list<list<string|int|float|null>>, left: int}
 */
class AttendanceReports
{
    public const NO_FILTERS = AttendanceQuery::NO_FILTERS;

    public const STUDENTS = ['daily', 'weekly', 'monthly', 'classes', 'sections', 'history', 'absence', 'late', 'percentage', 'consecutive'];

    public const STAFF = ['teachers', 'staff', 'staff_history', 'staff_late', 'early', 'staff_monthly'];

    public const OFFICE = ['overall', 'branches', 'comparison', 'sessions', 'trends', 'leave'];

    /** One list is never longer. What is left out is counted and said. */
    public const LIMIT = 20000;

    private const PRINT_ROWS = 1000;

    public function __construct(
        private readonly AttendanceQuery $query,
        private readonly AttendanceFigures $figures,
        private readonly AttendanceSettings $settings,
        private readonly AlertSettings $alerts,
        private readonly StudentAccess $access,
        private readonly FeePrinter $printer,
    ) {}

    /** @return array{students: list<string>, staff: list<string>, office: list<string>} What this person may open. */
    public function offered(User $user, bool $isOffice): array
    {
        return [
            'students' => self::STUDENTS,
            'staff' => $this->query->seesStaff($user) ? self::STAFF : [],
            'office' => $isOffice ? array_values(array_filter(self::OFFICE, fn (string $report): bool => $report !== 'branches' || $this->access->branchLimit($user) === null))
                : ['sessions', 'trends'],
        ];
    }

    public static function title(string $report): string
    {
        return (string) match ($report) {
            'daily' => __('Daily attendance'),
            'weekly' => __('Weekly attendance'),
            'monthly' => __('Monthly attendance'),
            'classes' => __('Attendance by class'),
            'sections' => __('Attendance by section'),
            'absence' => __('Absences'),
            'late' => __('Late arrivals'),
            'percentage' => __('Attendance percentage'),
            'consecutive' => __('Absent several days in a row'),
            'teachers' => __('Attendance of teachers'),
            'staff' => __('Attendance of other staff'),
            'staff_history' => __('Attendance records of staff'),
            'staff_late' => __('Late arrivals of staff'),
            'early' => __('Early departures of staff'),
            'staff_monthly' => __('Monthly attendance of staff'),
            'overall' => __('Overall attendance'),
            'branches' => __('Attendance by branch'),
            'comparison' => __('Comparison with the period before'),
            'sessions' => __('Attendance by session'),
            'trends' => __('Attendance trend'),
            'leave' => __('Leave summary'),
            default => __('Attendance records'),
        };
    }

    /**
     * @param  Filters  $filters
     * @return Report
     */
    public function make(string $report, User $user, array $filters): array
    {
        [$columns, $rows] = match ($report) {
            'daily' => $this->daily($user, $filters),
            'weekly' => $this->weekly($user, $filters),
            'monthly', 'percentage' => $this->perStudent($user, $filters, $report === 'percentage'),
            'classes', 'sections' => $this->places($user, $filters, $report === 'sections'),
            'absence' => $this->missed($user, $filters, 'absent'),
            'late' => $this->missed($user, $filters, 'late'),
            'consecutive' => $this->consecutive($user, $filters),
            'teachers' => $this->perPerson($user, $filters, 'staff'),
            'staff' => $this->perPerson($user, $filters, 'member'),
            'staff_monthly' => $this->perPerson($user, $filters, 'all', true),
            'staff_history' => $this->staffHistory($user, $filters),
            'staff_late' => $this->staffTimes($user, $filters, 'late'),
            'early' => $this->staffTimes($user, $filters, 'early'),
            'overall' => $this->overall($user, $filters),
            'branches' => $this->branches($user, $filters),
            'comparison' => $this->comparison($user, $filters),
            'sessions' => $this->sessions($user, $filters),
            'trends' => $this->trends($user, $filters),
            'leave' => $this->leave($user, $filters),
            default => $this->history($user, $filters),
        };
        $left = max(0, count($rows) - self::LIMIT);
        if (in_array($report, ['history', 'staff_history'], true) && $rows !== []) {
            // Read only as far as needed; the rest is counted by the database.
            $left = max(0, ($report === 'history' ? $this->query->records($user, $filters) : $this->query->staffRecords($user, $filters))->count() - count($rows));
        }

        return [
            'columns' => array_map(fn (array $column): array => ['label' => (string) $column[0], 'type' => $column[1] ?? 'text'], $columns),
            'rows' => array_slice(array_values($rows), 0, self::LIMIT),
            'left' => $left,
        ];
    }

    /** @param Report $data */
    public function print(string $report, array $data, string $subtitle): Response
    {
        $types = array_column($data['columns'], 'type');

        return $this->printer->page('documents.money-table', [
            'title' => self::title($report),
            'subtitle' => $subtitle,
            'left' => $data['left'] + max(0, count($data['rows']) - self::PRINT_ROWS),
            'tables' => [[
                'headings' => array_column($data['columns'], 'label'),
                'rows' => array_map(fn (array $row): array => array_map($this->printed(...), $row, $types), array_slice($data['rows'], 0, self::PRINT_ROWS)),
                'amounts' => [],
            ]],
        ]);
    }

    public static function status(?string $status): string
    {
        return (string) match ($status) {
            'present' => __('Present'),
            'absent' => __('Absent'),
            'late' => __('Late'),
            'half_day' => __('Half day'),
            'leave' => __('Leave'),
            'excused' => __('Excused'),
            null => __('Not marked'),
            default => $status,
        };
    }

    // ── Students ─────────────────────────────────────────────────────────────

    /**
     * Everybody on the last day of the period, also those nobody marked.
     *
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function daily(User $user, array $filters): array
    {
        $filters['from'] = $filters['to'];
        $sessions = array_values(array_filter($this->settings->sessions(), fn (array $session): bool => $filters['session'] === 'all' || $session['key'] === $filters['session']));
        $records = $this->query->records($user, $filters)->toBase()->get(['attendances.student_id', 'attendances.session', 'attendances.status', 'attendances.check_in', 'attendances.check_out'])
            ->groupBy('student_id');
        // Old records without a session get a column only on days that have some.
        $keys = [...array_column($sessions, 'key'), ...($records->flatten(1)->contains('session', AttendanceSettings::LEGACY) ? [AttendanceSettings::LEGACY] : [])];

        $rows = [];
        foreach ($this->ordered($user, $filters) as $student) {
            $own = $records->get($student->id, collect());
            $cells = [];
            foreach ($keys as $key) {
                $record = $own->firstWhere('session', $key);
                $times = $record === null ? '' : implode('–', array_filter([self::time($record->check_in), self::time($record->check_out)]));
                $cells[] = self::status($record?->status).($times === '' ? '' : " ({$times})");
            }
            $rows[] = [...$this->who($student), ...$cells];
        }

        return [[...$this->whoColumns(), ...array_map(fn (string $key): array => [$this->settings->name($key)], $keys)], $rows];
    }

    /**
     * The seven days up to the last one.
     *
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function weekly(User $user, array $filters): array
    {
        $last = CarbonImmutable::parse($filters['to']);
        $filters['from'] = $last->subDays(6)->toDateString();
        $days = array_map(fn (int $back): string => $last->subDays($back)->toDateString(), range(6, 0));
        $records = $this->query->records($user, $filters)->toBase()->orderBy('attendances.id')->get(['attendances.student_id', 'attendances.date', 'attendances.session', 'attendances.status'])
            ->groupBy(fn (object $row): string => $row->student_id.':'.substr((string) $row->date, 0, 10));

        $rows = [];
        foreach ($this->ordered($user, $filters) as $student) {
            $rows[] = [...$this->who($student), ...array_map(fn (string $day): string => $records->get($student->id.':'.$day, collect())
                ->map(fn (\stdClass $row): string => self::status($row->status))->implode(' / ') ?: '–', $days)];
        }

        return [[...$this->whoColumns(), ...array_map(fn (string $day): array => [CarbonImmutable::parse($day)->format('d-m')], $days)], $rows];
    }

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function perStudent(User $user, array $filters, bool $byRate): array
    {
        $counts = $this->countsBy($this->query->records($user, $filters), 'attendances.student_id', 'attendances.status');
        $limit = $this->alerts->all()['low_percent'];
        $rows = [];
        foreach ($this->ordered($user, $filters) as $student) {
            $own = $counts[$student->id] ?? [];
            $rate = Rate::here($own);
            if ($byRate && $rate === null) {
                continue;
            }
            $rows[] = [...$this->who($student), ...$this->cells($own), $rate, ...($limit === null ? [] : [$rate !== null && $rate < $limit ? __('Below :percent%', ['percent' => $limit]) : ''])];
        }
        $at = count($this->whoColumns()) + count($this->countColumns()) - 1;
        if ($byRate) {
            usort($rows, fn (array $one, array $two): int => $one[$at] <=> $two[$at]);
        }

        return [[...$this->whoColumns(), ...$this->countColumns(), ...($limit === null ? [] : [[__('Limit')]])], $rows];
    }

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function places(User $user, array $filters, bool $sections): array
    {
        $rows = $this->query->records($user, $filters)->join('classes', 'classes.id', '=', 'attendances.class_id')
            ->when($sections, fn (Builder $query) => $query->join('student_sections', 'student_sections.id', '=', 'attendances.section_id'))->toBase()
            ->selectRaw('classes.name as class, classes.sort_order, attendances.class_id'.($sections ? ', student_sections.name as section, attendances.section_id' : '').', attendances.status, COUNT(*) as total')
            ->groupBy(['classes.name', 'classes.sort_order', 'attendances.class_id', ...($sections ? ['student_sections.name', 'attendances.section_id'] : []), 'attendances.status'])
            ->orderBy('classes.sort_order')->orderBy('classes.name')->get()
            ->groupBy(fn (object $row): string => $row->class_id.':'.($sections ? $row->section_id : ''));
        $students = $this->query->students($user, $filters)->toBase()->groupBy('students.class_id', 'students.section_id')
            ->selectRaw('students.class_id, students.section_id, COUNT(*) as total')->get();

        return [
            [[__('Class')], ...($sections ? [[__('Section')]] : []), [__('Students now'), 'number'], ...$this->countColumns()],
            array_values($rows->map(function (Collection $own) use ($sections, $students): array {
                $first = $own->first();
                $here = $students->where('class_id', $first->class_id)->when($sections, fn (Collection $some) => $some->where('section_id', $first->section_id));

                return [$first->class, ...($sections ? [$first->section] : []), (int) $here->sum('total'), ...$this->counted($own->pluck('total', 'status')->all())];
            })->all()),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function history(User $user, array $filters): array
    {
        $names = $this->settings->names();
        $rows = $this->query->records($user, $filters)->leftJoin('classes', 'classes.id', '=', 'attendances.class_id')
            ->leftJoin('student_sections', 'student_sections.id', '=', 'attendances.section_id')->leftJoin('users as marker', 'marker.id', '=', 'attendances.marked_by')
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('attendances.status', $filters['status']))
            ->orderByDesc('attendances.date')->orderBy('classes.sort_order')->orderBy('students.name')->orderBy('attendances.id')->limit(self::LIMIT)->toBase()
            ->get(['attendances.date', 'attendances.session', 'students.name', 'students.admission_number', 'students.roll_number', 'classes.name as class', 'student_sections.name as section',
                'attendances.status', 'attendances.check_in', 'attendances.check_out', 'attendances.note', 'marker.name as marker']);

        return [
            [[__('Date'), 'date'], [__('Attendance session')], ...$this->whoColumns(), [__('Status')], [__('Came')], [__('Left')], [__('Note')], [__('Marked by')]],
            array_values($rows->map(fn (object $row): array => [
                substr((string) $row->date, 0, 10), $names[$row->session] ?? $row->session, $row->name, $row->admission_number ?? $row->roll_number, $row->class, $row->section,
                self::status($row->status), self::time($row->check_in), self::time($row->check_out), $row->note, $row->marker,
            ])->all()),
        ];
    }

    /**
     * Who was absent or late, most often first.
     *
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function missed(User $user, array $filters, string $status): array
    {
        $rows = $this->query->records($user, $filters)->toBase()->groupBy('attendances.student_id')
            ->selectRaw("attendances.student_id, SUM(CASE WHEN attendances.status = ? THEN 1 ELSE 0 END) as total, COUNT(DISTINCT CASE WHEN attendances.status = ? THEN attendances.date END) as days,
                MAX(CASE WHEN attendances.status = ? THEN attendances.date END) as latest, SUM(CASE WHEN attendances.status IN ('leave', 'excused') THEN 1 ELSE 0 END) as excused, COUNT(*) as marked", [$status, $status, $status])
            ->get()->filter(fn (object $row): bool => (int) $row->total > 0)->sortByDesc('total');
        $students = $this->named($rows->pluck('student_id'));

        return [
            [...$this->whoColumns(), [$status === 'absent' ? __('Sessions absent') : __('Times late'), 'number'], [__('Days'), 'number'], [__('Latest'), 'date'],
                [__('Leave and excused'), 'number'], [__('Sessions marked'), 'number']],
            array_values($rows->map(fn (object $row): ?array => ($student = $students->get($row->student_id)) === null ? null : [
                ...$this->who($student), (int) $row->total, (int) $row->days, substr((string) $row->latest, 0, 10), (int) $row->excused, (int) $row->marked,
            ])->filter()->all()),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function consecutive(User $user, array $filters): array
    {
        $limit = $this->alerts->all()['consecutive_threshold'];
        $ids = $this->query->records($user, $filters)->where('students.status', 'active')->where('attendances.status', 'absent')->distinct()->pluck('attendances.student_id')->map(fn (mixed $value): int => (int) $value)->values()->all();
        $streaks = collect(Streaks::open($ids, $filters['to']))->filter(fn (array $streak): bool => $streak['days'] >= $limit)->sortByDesc('days');
        $students = $this->named($streaks->keys());

        return [
            [...$this->whoColumns(), [__('Days in a row'), 'number'], [__('Since'), 'date'], [__('Latest'), 'date']],
            array_values($streaks->map(fn (array $streak, int $id): ?array => ($student = $students->get($id)) === null ? null
                : [...$this->who($student), $streak['days'], $streak['since'], $streak['last']])->filter()->all()),
        ];
    }

    // ── Teachers and staff ───────────────────────────────────────────────────

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function perPerson(User $user, array $filters, string $role, bool $byMonth = false): array
    {
        $month = $byMonth ? 'SUBSTR(staff_attendances.date, 1, 7)' : "''";
        $counts = $this->query->staffRecords($user, $filters, $role)->toBase()
            ->selectRaw("staff_attendances.user_id, {$month} as month, staff_attendances.status, COUNT(*) as total")
            ->groupByRaw("staff_attendances.user_id, {$month}, staff_attendances.status")->get()->groupBy('month')->sortKeysDesc();
        $people = $this->query->staff($user, $filters, $role)->orderBy('users.name')->get(['users.id', 'users.name']);
        $branches = Branch::query()->pluck('name', 'id');

        $rows = [];
        foreach ($byMonth ? $counts->keys() : [''] as $key) {
            $ofMonth = $counts->get($key, collect())->groupBy('user_id');
            foreach ($people as $person) {
                $own = $ofMonth->get($person->id, collect())->pluck('total', 'status')->all();
                if ($byMonth && $own === []) {
                    continue;
                }
                $rows[] = [...($byMonth ? [$key] : []), $person->name, self::role($person->pivot->role), $branches[$person->pivot->branch_id ?? 0] ?? '', ...$this->counted($own)];
            }
        }

        return [[...($byMonth ? [[__('Month')]] : []), [__('Name')], [__('Role')], [__('Branch')], ...$this->countColumns()], $rows];
    }

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function staffHistory(User $user, array $filters): array
    {
        $names = $this->settings->names();
        $rows = $this->query->staffRecords($user, $filters)->leftJoin('users as marker', 'marker.id', '=', 'staff_attendances.marked_by')
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('staff_attendances.status', $filters['status']))
            ->orderByDesc('staff_attendances.date')->orderBy('users.name')->orderBy('staff_attendances.id')->limit(self::LIMIT)->toBase()
            ->get(['staff_attendances.date', 'staff_attendances.session', 'users.name', 'staff_attendances.role_snapshot', 'staff_attendances.status',
                'staff_attendances.check_in', 'staff_attendances.check_out', 'staff_attendances.note', 'marker.name as marker']);

        return [
            [[__('Date'), 'date'], [__('Attendance session')], [__('Name')], [__('Role')], [__('Status')], [__('Came')], [__('Left')], [__('Note')], [__('Marked by')]],
            array_values($rows->map(fn (object $row): array => [
                substr((string) $row->date, 0, 10), $names[$row->session] ?? $row->session, $row->name, self::role($row->role_snapshot), self::status($row->status),
                self::time($row->check_in), self::time($row->check_out), $row->note, $row->marker,
            ])->all()),
        ];
    }

    /**
     * Late arrivals and early departures. Minutes only where a session has hours.
     *
     * @param  Filters  $filters
     * @param  'late'|'early'  $what
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function staffTimes(User $user, array $filters, string $what): array
    {
        $names = $this->settings->names();
        $clock = app(SessionClock::class);
        $records = $this->query->staffRecords($user, $filters)
            ->when($what === 'late', fn (Builder $query) => $query->where('staff_attendances.status', 'late'), fn (Builder $query) => $query->whereNotNull('staff_attendances.check_out'))
            ->orderByDesc('staff_attendances.date')->orderBy('users.name')->toBase()
            ->get(['staff_attendances.date', 'staff_attendances.session', 'users.name', 'staff_attendances.role_snapshot', 'staff_attendances.check_in', 'staff_attendances.check_out', 'staff_attendances.note']);

        $rows = [];
        foreach ($records as $record) {
            $session = $this->settings->session($record->session);
            $time = self::time($what === 'late' ? $record->check_in : $record->check_out);
            if ($what === 'early' && ($time === null || ! $clock->leavesEarly($session, $time))) {
                continue;
            }
            $planned = $session[$what === 'late' ? 'starts' : 'ends'] ?? null;
            $minutes = $planned === null || $time === null ? null : max(0, (int) round(($what === 'late' ? 1 : -1) * (strtotime($time) - strtotime($planned)) / 60));
            $rows[] = [substr((string) $record->date, 0, 10), $names[$record->session] ?? $record->session, $record->name, self::role($record->role_snapshot), $planned, $time, $minutes, $record->note];
        }

        return [[[__('Date'), 'date'], [__('Attendance session')], [__('Name')], [__('Role')], [$what === 'late' ? __('Starts') : __('Ends')], [$what === 'late' ? __('Came') : __('Left')],
            [$what === 'late' ? __('Minutes late') : __('Minutes early'), 'number'], [__('Note')]], $rows];
    }

    // ── Office ───────────────────────────────────────────────────────────────

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function overall(User $user, array $filters): array
    {
        $of = fn (Builder $query, string $table): array => $query->toBase()->groupBy("{$table}.status")->selectRaw("{$table}.status, COUNT(*) as total")->pluck('total', 'status')->all();
        $rows = [[__('Students'), $this->query->students($user, $filters)->count(), ...$this->counted($of($this->query->records($user, $filters), 'attendances'))]];
        if ($this->query->seesStaff($user)) {
            foreach (['staff' => __('Teachers'), 'member' => __('Other staff')] as $role => $name) {
                $rows[] = [$name, $this->query->staff($user, $filters, $role)->count(), ...$this->counted($of($this->query->staffRecords($user, $filters, $role), 'staff_attendances'))];
            }
        }

        return [[[__('Group')], [__('People now'), 'number'], ...$this->countColumns()], $rows];
    }

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function branches(User $user, array $filters): array
    {
        $counts = $this->countsBy($this->query->records($user, $filters), 'students.branch_id', 'attendances.status');
        $students = $this->query->students($user, $filters)->toBase()->groupBy('students.branch_id')->selectRaw('students.branch_id, COUNT(*) as total')->pluck('total', 'branch_id');
        $rows = Branch::query()->orderBy('name')->pluck('name', 'id')->map(fn (string $name, int $id): array => [$name, (int) ($students[$id] ?? 0), ...$this->counted($counts[$id] ?? [])])->values()->all();
        if (isset($counts['']) || isset($students[''])) {
            $rows[] = [__('Without a branch'), (int) ($students[''] ?? 0), ...$this->counted($counts[''] ?? [])];
        }

        return [[[__('Branch')], [__('Students now'), 'number'], ...$this->countColumns()], $rows];
    }

    /**
     * Each class now and in the period of the same length before.
     *
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function comparison(User $user, array $filters): array
    {
        $from = CarbonImmutable::parse($filters['from']);
        $days = (int) $from->diffInDays(CarbonImmutable::parse($filters['to'])) + 1;
        $before = [...$filters, 'from' => $from->subDays($days)->toDateString(), 'to' => $from->subDay()->toDateString()];
        $now = $this->countsBy($this->query->records($user, $filters), 'attendances.class_id', 'attendances.status');
        $then = $this->countsBy($this->query->records($user, $before), 'attendances.class_id', 'attendances.status');

        $rows = [];
        foreach ($this->query->classes($user, $filters) as $class) {
            [$rate, $old] = [Rate::here($now[$class->id] ?? []), Rate::here($then[$class->id] ?? [])];
            if ($rate !== null || $old !== null) {
                $rows[] = [$class->name, $rate, $old, $rate === null || $old === null ? null : round($rate - $old, 1)];
            }
        }
        usort($rows, fn (array $one, array $two): int => ($two[1] ?? -1) <=> ($one[1] ?? -1));

        return [[[__('Class')], [__('This period'), 'percent'], [__('Period before'), 'percent'], [__('Difference'), 'number']], $rows];
    }

    /**
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function sessions(User $user, array $filters): array
    {
        $counts = $this->countsBy($this->query->records($user, $filters), 'attendances.session', 'attendances.status');
        $names = $this->settings->names();
        $rows = [];
        foreach ([...array_keys($names), ...array_diff(array_keys($counts), array_keys($names))] as $key) {
            if (isset($counts[$key])) {
                $rows[] = [$names[$key] ?? $key, ...$this->counted($counts[$key])];
            }
        }

        return [[[__('Attendance session')], ...$this->countColumns()], $rows];
    }

    /**
     * By day, and by month when the period is long.
     *
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function trends(User $user, array $filters): array
    {
        $byDay = CarbonImmutable::parse($filters['from'])->diffInDays(CarbonImmutable::parse($filters['to'])) <= 62;
        $rows = array_map(fn (array $row): array => [$row['period'], $row['present'], $row['late'], $row['half_day'], $row['absent'], $row['leave'], $row['excused'], $row['marked'], $row['percentage']],
            $this->figures->trend($user, $filters, $byDay ? 'day' : 'month'));

        return [[$byDay ? [__('Date'), 'date'] : [__('Month')], ...$this->countColumns()], $rows];
    }

    /**
     * Leave that touches the period.
     *
     * @param  Filters  $filters
     * @return array{list<array<int, string>>, list<list<string|int|float|null>>}
     */
    private function leave(User $user, array $filters): array
    {
        $staff = $this->query->seesStaff($user) && $filters['class'].$filters['department'].$filters['section'].$filters['student'] === ''
            ? $this->query->staff($user, $filters)->pluck('users.id')->all() : [];
        $leaves = LeaveRequest::query()->with(['student:id,name,class_id,tenant_id', 'student.class:id,name,tenant_id', 'user:id,name', 'decider:id,name'])
            ->whereDate('from_date', '<=', $filters['to'])->whereDate('to_date', '>=', $filters['from'])
            ->where(fn (Builder $query) => $query->whereIn('student_id', $this->query->students($user, $filters)->select('students.id'))->orWhereIn('user_id', $staff))
            ->orderByDesc('from_date')->orderByDesc('id')->limit(self::LIMIT)->get();

        return [
            [[__('Name')], [__('Kind')], [__('Class')], [__('From'), 'date'], [__('To'), 'date'], [__('Days'), 'number'], [__('Reason')], [__('Status')], [__('Answered by')]],
            array_values($leaves->map(fn (LeaveRequest $leave): array => [
                $leave->student->name ?? $leave->user?->name, $leave->user_id === null ? __('Student') : __('Staff'), $leave->student?->class?->name,
                $leave->from_date->toDateString(), $leave->to_date->toDateString(), (int) $leave->from_date->diffInDays($leave->to_date) + 1, $leave->reason,
                match ($leave->status) {
                    'approved' => __('Approved'), 'rejected' => __('Refused'), default => __('Waiting')
                }, $leave->decider?->name,
            ])->all()),
        ];
    }

    // ── Shared ───────────────────────────────────────────────────────────────

    /**
     * @param  Filters  $filters
     * @return Collection<int, Student> In the order of a register.
     */
    private function ordered(User $user, array $filters): Collection
    {
        return $this->query->students($user, $filters)->leftJoin('classes', 'classes.id', '=', 'students.class_id')
            ->with(['class:id,name,tenant_id', 'section:id,name,tenant_id'])->orderBy('classes.sort_order')->orderBy('classes.name')->orderBy('students.name')
            ->limit(self::LIMIT + 1)->get(['students.id', 'students.name', 'students.admission_number', 'students.roll_number', 'students.class_id', 'students.section_id'])->toBase();
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, Student>
     */
    private function named(Collection $ids): Collection
    {
        return Student::query()->whereKey($ids->all())->with(['class:id,name,tenant_id', 'section:id,name,tenant_id'])
            ->get(['id', 'name', 'admission_number', 'roll_number', 'class_id', 'section_id'])->keyBy('id')->toBase();
    }

    /** @return list<string|null> */
    private function who(Student $student): array
    {
        return [$student->name, $student->admission_number ?? $student->roll_number, $student->class?->name, $student->section?->name];
    }

    /** @return list<array<int, string>> */
    private function whoColumns(): array
    {
        return [[__('Student')], [__('Number')], [__('Class')], [__('Section')]];
    }

    /** @return list<array<int, string>> */
    private function countColumns(): array
    {
        return [[__('Present'), 'number'], [__('Late'), 'number'], [__('Half day'), 'number'], [__('Absent'), 'number'], [__('Leave'), 'number'], [__('Excused'), 'number'],
            [__('Sessions marked'), 'number'], [__('Attendance %'), 'percent']];
    }

    /**
     * @param  array<string, int|string|null>  $counts
     * @return list<int>
     */
    private function cells(array $counts): array
    {
        return [...array_map(fn (string $status): int => (int) ($counts[$status] ?? 0), ['present', 'late', 'half_day', 'absent', 'leave', 'excused']), array_sum(array_map(intval(...), $counts))];
    }

    /**
     * @param  array<string, int|string|null>  $counts
     * @return list<int|float|null>
     */
    private function counted(array $counts): array
    {
        return [...$this->cells($counts), Rate::here($counts)];
    }

    /**
     * @param  Builder<covariant Attendance|StaffAttendance>  $query
     * @return array<int|string, array<string, int>>
     */
    private function countsBy(Builder $query, string $by, string $status): array
    {
        $counts = [];
        foreach ($query->toBase()->groupBy($by, $status)->selectRaw("{$by} as own, {$status} as status, COUNT(*) as total")->get() as $row) {
            $counts[$row->own ?? ''][$row->status] = (int) $row->total;
        }

        return $counts;
    }

    private static function role(?string $role): string
    {
        return $role === Tenant::ROLE_STAFF ? (string) __('Teacher') : (string) __('Staff');
    }

    private static function time(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }

    /** A cell on paper. Days and "08:30–12:00" keep their order in Urdu and stay on one line. */
    private function printed(string|int|float|null $cell, string $type): string|int|float|null
    {
        $whole = fn (string $text): string => "\u{2066}{$text}\u{2069}";

        return match (true) {
            $cell === null || $cell === '' => $cell,
            $type === 'percent' => $whole("{$cell}%"),
            $type === 'date' => $whole(str_replace('-', "\u{2011}", TeachingCalendar::day((string) $cell)->format('d-m-Y'))),
            $type === 'text' => preg_replace_callback('/\d+(?::\d+)?–\d+(?::\d+)?/u', fn (array $range): string => $whole($range[0]), (string) $cell),
            default => $cell,
        };
    }
}
