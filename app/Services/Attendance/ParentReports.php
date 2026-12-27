<?php

namespace App\Services\Attendance;

use App\Jobs\DeliverAttendanceAlert;
use App\Models\Attendance;
use App\Models\AttendanceAlertLog;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\Finance\FeePrinter;
use App\Support\MoneyText;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Traits\Localizable;

/**
 * The attendance of a student over a week or a month, as the parents get it.
 * The list of the office, the sheet and the messages count the same records.
 * What was sent is kept with the other attendance messages.
 *
 * @phpstan-type Period array{kind: 'week'|'month', from: string, to: string}
 */
class ParentReports
{
    use Localizable;

    /** Kind of report => how the message log calls it. */
    public const KINDS = ['week' => 'report_week', 'month' => 'report_month'];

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
    ) {}

    /**
     * The week or month a day is in. A week begins after the weekly day off, and
     * on Monday where every day is a working day.
     *
     * @return Period
     */
    public function period(string $kind, string $date): array
    {
        $day = CarbonImmutable::parse($date);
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
    public function link(Student $student, string $kind, string $from): string
    {
        return url(URL::temporarySignedRoute('attendance.shared-report', now()->addDays(self::LINK_DAYS),
            // Two madrasas can have a student with the same number, so the link says which one.
            ['student' => $student->id, 'kind' => $kind, 'from' => $from, 'madrasa' => $student->tenant_id], absolute: false));
    }

    public static function title(string $kind, ?string $locale = null): string
    {
        return (string) ($kind === 'week' ? __('Weekly attendance report', [], $locale) : __('Monthly attendance report', [], $locale));
    }

    /** @param Period $period */
    public static function when(array $period): string
    {
        $day = fn (string $date): string => MoneyText::day(CarbonImmutable::parse($date));

        return $period['kind'] === 'month' ? MoneyText::month(substr($period['from'], 0, 7)) : $day($period['from']).' – '.$day($period['to']);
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
     * One page for each student.
     *
     * @param  Collection<int, Student>  $students
     * @param  Period  $period
     */
    public function print(Collection $students, array $period, int $left = 0): Response
    {
        return $this->printer->page('documents.attendance-report', [
            'title' => self::title($period['kind']),
            'when' => self::when($period),
            'period' => $period,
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

            return [
                'student' => $student,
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
