<?php

namespace App\Services\Attendance;

use App\Jobs\DeliverAttendanceAlert;
use App\Models\Attendance;
use App\Models\AttendanceAlertLog;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\Finance\FeePrinter;
use App\Support\MoneyText;
use App\Support\PdfWriter;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Traits\Localizable;

/**
 * The attendance of a student over a week, a month, a year or any other time, as
 * the parents get it.
 * The list of the office, the sheet and the messages count the same records.
 * What was sent is kept with the other attendance messages.
 *
 * @phpstan-type Period array{kind: 'week'|'month'|'year'|'custom', from: string, to: string}
 */
class ParentReports
{
    use Localizable;

    /** @var array<string, int> */
    private array $working = [];

    /** Kind of report => how the message log calls it. */
    public const KINDS = ['week' => 'report_week', 'month' => 'report_month', 'year' => 'report_year', 'custom' => 'report_custom'];

    /** A longer time is shown month by month, not day by day. */
    private const DAY_BY_DAY = 45;

    /** The longest time one report covers. */
    private const LONGEST = 366;

    /** Whom to send to: only those never tried, also those that did not arrive, or everybody once more. */
    public const NEW = 'new';

    public const MISSING = 'missing';

    public const AGAIN = 'again';

    /** How many days a link in a message keeps working. */
    private const LINK_DAYS = 60;

    private const COUNTED = ['present', 'late', 'half_day', 'absent', 'leave', 'excused'];

    public function __construct(
        private readonly AttendanceSettings $settings,
        private readonly AlertSettings $alerts,
        private readonly SessionClock $clock,
        private readonly FeePrinter $printer,
        private readonly PdfWriter $pdf,
        private readonly TenantContext $context,
    ) {}

    /**
     * The week, month or year a day is in. A week begins after the weekly day off,
     * and on Monday where every day is a working day. A time of its own goes from
     * that day to $to.
     *
     * @return Period
     */
    public function period(string $kind, string $date, ?string $to = null): array
    {
        $day = CarbonImmutable::parse($date);
        if ($kind === 'custom') {
            $last = CarbonImmutable::parse($to ?? $date);
            [$from, $last] = $last->lessThan($day) ? [$last, $day] : [$day, $last];

            return ['kind' => 'custom', 'from' => max($from->toDateString(), $last->subDays(self::LONGEST - 1)->toDateString()), 'to' => $last->toDateString()];
        }
        if ($kind === 'year') {
            return ['kind' => 'year', 'from' => $day->startOfYear()->toDateString(), 'to' => $day->endOfYear()->toDateString()];
        }
        if ($kind === 'month') {
            return ['kind' => 'month', 'from' => $day->startOfMonth()->toDateString(), 'to' => $day->endOfMonth()->toDateString()];
        }
        $from = $day->subDays(($day->dayOfWeek - $this->firstDay() + 7) % 7);

        return ['kind' => 'week', 'from' => $from->toDateString(), 'to' => $from->addDays(6)->toDateString()];
    }

    /**
     * @param  Period  $period
     * @return Period
     */
    public function beside(array $period, int $step): array
    {
        if ($period['kind'] === 'custom') {
            // As many days, right before or right after.
            [$from, $to] = [CarbonImmutable::parse($period['from']), CarbonImmutable::parse($period['to'])];
            $days = $step * ((int) $from->diffInDays($to) + 1);

            return ['kind' => 'custom', 'from' => $from->addDays($days)->toDateString(), 'to' => $to->addDays($days)->toDateString()];
        }

        return $this->period($period['kind'], $step < 0
            ? CarbonImmutable::parse($period['from'])->subDay()->toDateString()
            : CarbonImmutable::parse($period['to'])->addDay()->toDateString());
    }

    /** @param Period $period */
    public function until(array $period): string
    {
        return min($period['to'], $this->clock->today());
    }

    /**
     * @param  array<int, int>  $studentIds
     * @param  Period  $period
     * @return array<int, array<string, int>> Student => status => how often.
     */
    public function counts(array $studentIds, array $period): array
    {
        $counts = [];
        foreach (array_chunk($studentIds, 500) as $ids) {
            $rows = Days::between(Attendance::query(), 'date', $period['from'], $period['to'])->whereIn('student_id', $ids)->toBase()
                ->groupBy('student_id', 'status')->selectRaw('student_id, status, COUNT(*) as total')->get();
            foreach ($rows as $row) {
                $counts[(int) $row->student_id][$row->status] = (int) $row->total;
            }
        }

        return $counts;
    }

    /** @param Period $period */
    public function logKey(array $period): string
    {
        return self::KINDS[$period['kind']].":{$period['from']}:{$this->until($period)}";
    }

    /**
     * Puts the reports on their way, one message per student. Who has no mark in
     * the period gets none.
     *
     * @param  array<int, int>  $studentIds
     * @param  Period  $period
     * @param  self::NEW|self::MISSING|self::AGAIN  $whom
     * @return array{sent: int, before: int, empty: int}
     */
    public function send(Tenant $tenant, array $studentIds, array $period, string $whom = self::MISSING): array
    {
        $key = $this->logKey($period);
        $counts = $this->counts($studentIds, $period);
        $answer = ['sent' => 0, 'before' => 0, 'empty' => 0];
        foreach ($studentIds as $id) {
            if (! isset($counts[$id])) {
                $answer['empty']++;

                continue;
            }
            $log = AttendanceAlertLog::query()->createOrFirst(['student_id' => $id, 'event_key' => $key], [
                'alert_type' => self::KINDS[$period['kind']], 'alert_date' => $this->until($period), 'session' => '',
                'occurrences' => array_sum($counts[$id]), 'status' => 'pending',
            ]);
            if (! $log->wasRecentlyCreated && ! $this->reopen($log, $whom)) {
                $answer['before']++;

                continue;
            }
            DeliverAttendanceAlert::dispatch((int) $tenant->id, $log->id);
            $answer['sent']++;
        }

        return $answer;
    }

    /** Two people who press at the same time send it once: only one of them finds the old status. */
    private function reopen(AttendanceAlertLog $log, string $whom): bool
    {
        $from = match ($whom) {
            self::AGAIN => ['sent', 'partial', 'failed', 'skipped'],
            self::MISSING => ['partial', 'failed', 'skipped'],
            default => [],
        };

        return $from !== [] && AttendanceAlertLog::query()->whereKey($log->id)->whereIn('status', $from)
            // Without its results every channel is used again; with them only those that failed.
            ->update(['status' => 'pending', ...($whom === self::AGAIN ? ['delivery_results' => null, 'sent_at' => null] : [])]) === 1;
    }

    /** @return Period|null The report a message is about, or null for an ordinary alert. */
    public static function ofLog(AttendanceAlertLog $log): ?array
    {
        $kind = array_search($log->alert_type, self::KINDS, true);
        $parts = explode(':', (string) $log->event_key);

        return $kind === false || count($parts) !== 3 ? null : ['kind' => $kind, 'from' => $parts[1], 'to' => $parts[2]];
    }

    /** Opens the report without an account, for the parents the message goes to. */
    public function link(Student $student, string $kind, string $from, ?string $to = null): string
    {
        return url(URL::temporarySignedRoute('attendance.shared-report', now()->addDays(self::LINK_DAYS),
            // Two madrasas can have a student with the same number, so the link says which one.
            ['student' => $student->id, 'kind' => $kind, 'from' => $from, 'madrasa' => $student->tenant_id, ...($kind === 'custom' ? ['to' => $to ?? $from] : [])], absolute: false));
    }

    public static function title(string $kind, ?string $locale = null): string
    {
        return (string) match ($kind) {
            'week' => __('Weekly attendance report', [], $locale),
            'month' => __('Monthly attendance report', [], $locale),
            'year' => __('Yearly attendance report', [], $locale),
            default => __('Attendance report', [], $locale),
        };
    }

    /** @param Period $period */
    public static function when(array $period): string
    {
        $day = fn (string $date): string => MoneyText::day(CarbonImmutable::parse($date));

        return match ($period['kind']) {
            'month' => MoneyText::month(substr($period['from'], 0, 7)),
            'year' => substr($period['from'], 0, 4),
            default => $day($period['from']).' – '.$day($period['to']),
        };
    }

    /**
     * The report in one sentence, for a message.
     *
     * @param  Period  $period
     * @param  array<string, int>  $counts
     */
    public function text(string $student, array $period, array $counts, string $locale): string
    {
        return $this->withLocale($locale, function () use ($student, $period, $counts): string {
            $of = fn (string ...$status): int => array_sum(array_intersect_key($counts, array_flip($status)));
            $rate = Rate::here($counts);

            return __('Attendance of :name for :period: :percent. Present :present, late :late, absent :absent, leave :leave.', [
                'name' => $student, 'period' => self::when($period), 'percent' => $rate === null ? '—' : "{$rate}%",
                'present' => $of('present', 'half_day'), 'late' => $of('late'), 'absent' => $of('absent'), 'leave' => $of('leave', 'excused'),
            ]);
        });
    }

    /**
     * The report as a message a parent can pass on. It is about one student only.
     *
     * @param  Period  $period
     * @param  array<string, int>  $counts
     */
    public function shareText(Student $student, array $period, array $counts, string $locale): string
    {
        return $this->withLocale($locale, function () use ($student, $period, $counts): string {
            $of = fn (string ...$status): int => array_sum(array_intersect_key($counts, array_flip($status)));
            $rate = Rate::here($counts);
            $marked = array_sum($counts);

            return implode("\n", array_filter([
                '*'.($this->context->current()->name ?? '').' – '.__('Attendance report').'*', '',
                __('Student: :value', ['value' => $student->name]),
                $student->class === null ? null : __('Class: :value', ['value' => $student->class->name]),
                $student->section === null ? null : __('Section: :value', ['value' => $student->section->name]),
                __('Period: :value', ['value' => self::when($period)]), '',
                __('Total working days: :value', ['value' => $this->workingDays($period, $student->branch_id)]),
                // With two sessions a day there are more marks than days, so it is said.
                __('Sessions marked: :value', ['value' => $marked]),
                __('Present: :value', ['value' => $of('present', 'half_day')]),
                __('Absent: :value', ['value' => $of('absent')]),
                __('Leave: :value', ['value' => $of('leave', 'excused')]),
                __('Late: :value', ['value' => $of('late')]),
                __('Attendance percentage: :value', ['value' => $rate === null ? '—' : "{$rate}%"]),
            ], is_string(...)));
        });
    }

    /**
     * Days of the period up to today on which the madrasa was open.
     *
     * @param  Period  $period
     */
    public function workingDays(array $period, ?int $branchId): int
    {
        $key = implode('|', [$period['from'], $this->until($period), (int) $branchId]);

        return $this->working[$key] ??= $this->countWorkingDays($period['from'], $this->until($period), $branchId);
    }

    private function countWorkingDays(string $from, string $to, ?int $branchId): int
    {
        $count = 0;
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $count += $this->clock->dayOff($day->toDateString(), $branchId) === null ? 1 : 0;
        }

        return $count;
    }

    /** @param Period $period */
    private static function layout(array $period): string
    {
        return match (true) {
            $period['kind'] === 'month' => 'calendar',
            CarbonImmutable::parse($period['from'])->diffInDays(CarbonImmutable::parse($period['to'])) < self::DAY_BY_DAY => 'days',
            default => 'months',
        };
    }

    /**
     * The report of one student for the pages of the student and the parents.
     *
     * @param  Period  $period
     * @return array<string, mixed>
     */
    public function family(Student $student, array $period, string $url): array
    {
        $student->loadMissing(['class:id,name,tenant_id', 'section:id,name,tenant_id']);
        $sheet = $this->sheets(collect([$student]), $period)[0];
        $counts = array_filter($sheet['counts']);
        $asked = http_build_query(['kind' => $period['kind'], 'from' => $period['from'], ...($period['kind'] === 'custom' ? ['to' => $period['to']] : [])]);

        return [
            'period' => [
                ...$period, 'when' => self::when($period), 'until' => $this->until($period),
                'before' => $this->beside($period, -1), 'after' => $period['to'] < $this->clock->today() ? $this->beside($period, 1) : null,
            ],
            'today' => $this->clock->today(),
            'layout' => self::layout($period),
            'working' => $sheet['working'], 'marked' => $sheet['marked'], 'counts' => (object) $counts, 'rate' => $sheet['rate'], 'rateBefore' => $sheet['before'],
            'sessions' => $sheet['by_session'],
            'months' => self::layout($period) === 'months' ? $sheet['months'] : [],
            'days' => self::layout($period) === 'months' ? [] : array_values(array_filter(array_map(fn (array $day): ?array => $day['ahead'] ? null : [
                'date' => $day['date']->toDateString(), 'off' => $day['off'],
                'marks' => array_values(array_filter(array_map(fn (?Attendance $mark, string $session): ?array => $mark === null ? null : [
                    'session' => $session, 'status' => $mark->status, 'time' => $mark->check_in === null ? null : substr($mark->check_in, 0, 5),
                ], $day['marks'], $sheet['sessions']))),
            ], $sheet['days']))),
            'share' => $sheet['marked'] === 0 ? null : $this->shareText($student, $period, $counts, app()->getLocale()),
            'print' => "{$url}?{$asked}", 'pdf' => "{$url}?{$asked}&format=pdf",
        ];
    }

    /**
     * The same report as a file.
     *
     * @param  Period  $period
     */
    public function file(Student $student, array $period): string
    {
        $student->loadMissing(['class:id,name,tenant_id', 'section:id,name,tenant_id', 'academicSession:id,name,tenant_id']);

        return $this->pdf->make('documents.pdf.attendance-report', [
            'when' => self::when($period), 'sheet' => $this->sheets(collect([$student]), $period)[0], 'layout' => self::layout($period),
            'until' => $this->until($period) < $period['to'] ? $this->until($period) : null,
        ], self::title($period['kind']), ['photo' => $this->photo($student)]);
    }

    /** @param Period $period */
    public static function fileName(Student $student, array $period): string
    {
        return PdfWriter::fileName("attendance {$student->name} {$period['from']} {$period['to']}");
    }

    private function photo(Student $student): ?string
    {
        $path = (string) $student->photo;
        $disk = Storage::disk('private');

        return $path !== '' && ! str_contains($path, '..') && $disk->exists($path) ? $disk->get($path) : null;
    }

    /**
     * One page for each student.
     *
     * @param  Collection<int, Student>  $students
     * @param  Period  $period
     */
    public function print(Collection $students, array $period, int $left = 0): Response
    {
        (new EloquentCollection($students->all()))->loadMissing('academicSession:id,name,tenant_id');

        return $this->printer->page('documents.attendance-report', [
            'title' => self::title($period['kind']),
            'when' => self::when($period),
            'period' => $period,
            'layout' => self::layout($period),
            'until' => $this->until($period) < $period['to'] ? $this->until($period) : null,
            // Empty places before the first day, so that a week starts at its own beginning.
            'lead' => (CarbonImmutable::parse($period['from'])->dayOfWeek - $this->firstDay() + 7) % 7,
            'sheets' => $this->sheets($students, $period),
            'left' => $left,
        ]);
    }

    /**
     * @param  Collection<int, Student>  $students
     * @param  Period  $period
     * @return list<array<string, mixed>>
     */
    public function sheets(Collection $students, array $period): array
    {
        $ids = array_values($students->map(fn (Student $student): int => (int) $student->id)->all());
        $before = $this->counts($ids, $this->beside($period, -1));
        $records = Days::between(Attendance::query(), 'date', $period['from'], $period['to'])->whereIn('student_id', $ids)
            ->orderBy('date')->orderBy('id')->get(['id', 'tenant_id', 'student_id', 'date', 'session', 'status', 'check_in', 'check_out'])->groupBy('student_id');
        $names = $this->settings->names();
        $limit = $this->alerts->all()['low_percent'];
        $today = $this->clock->today();

        return array_values($students->map(function (Student $student) use ($records, $before, $period, $names, $limit, $today): array {
            $own = $records->get($student->id, collect());
            $counts = $own->countBy('status')->all();
            $rate = Rate::here($counts);
            // The sessions of the class, and those it had when these records were made.
            $sessions = array_values(array_unique([...array_column($this->settings->sessions($student->class_id), 'key'), ...$own->pluck('session')->all()]));
            $order = array_flip(array_keys($names));
            usort($sessions, fn (string $one, string $two): int => ($order[$one] ?? 99) <=> ($order[$two] ?? 99));
            $byDay = $own->groupBy(fn (Attendance $record): string => $record->date->toDateString());

            $days = [];
            for ($day = CarbonImmutable::parse($period['from']); $day->toDateString() <= $period['to']; $day = $day->addDay()) {
                $date = $day->toDateString();
                $marks = $byDay->get($date, collect())->keyBy('session');
                $days[] = [
                    'date' => $day,
                    // Marks win: a madrasa may take attendance on a day off.
                    'off' => $marks->isEmpty() ? $this->clock->dayOff($date, $student->branch_id) : null,
                    'ahead' => $date > $today,
                    'marks' => array_map(fn (string $session): ?Attendance => $marks->get($session), $sessions),
                ];
            }

            $group = fn (Collection $marks): array => ['counts' => $some = $marks->countBy('status')->all(), 'marked' => $marks->count(), 'rate' => Rate::here($some)];

            return [
                'student' => $student,
                'working' => $this->workingDays($period, $student->branch_id),
                'by_session' => array_map(fn (string $key): array => ['name' => $names[$key] ?? $this->settings->name($key), ...$group($own->where('session', $key))], $sessions),
                'months' => array_values($own->groupBy(fn (Attendance $record): string => $record->date->format('Y-m'))
                    ->map(fn (Collection $marks, string $month): array => ['month' => $month, ...$group($marks)])->all()),
                'sessions' => array_map(fn (string $key): string => $names[$key] ?? $this->settings->name($key), $sessions),
                'days' => $days,
                'counts' => array_map(fn (string $status): int => $counts[$status] ?? 0, array_combine(self::COUNTED, self::COUNTED)),
                'marked' => $own->count(),
                'rate' => $rate,
                'before' => Rate::here($before[$student->id] ?? []),
                'notable' => $own->where('status', '!=', 'present')->map(fn (Attendance $record): array => [
                    'date' => $record->date, 'session' => $names[$record->session] ?? $this->settings->name($record->session), 'status' => $record->status,
                    'time' => $record->check_in === null ? null : substr($record->check_in, 0, 5),
                ])->values()->all(),
                'full' => $own->isNotEmpty() && ($counts['present'] ?? 0) === $own->count(),
                // The madrasa's own limit, or no judgement at all.
                'limit' => $limit !== null && $rate !== null && $rate < $limit ? $limit : null,
            ];
        })->all());
    }

    /** The first working day after a day off. */
    private function firstDay(): int
    {
        $working = $this->settings->all()['working_days'];
        foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
            if (in_array($day, $working, true) && ! in_array(($day + 6) % 7, $working, true)) {
                return $day;
            }
        }

        return 1;
    }
}
