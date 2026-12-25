<?php

namespace App\Jobs;

use App\Models\Attendance;
use App\Models\AttendanceAlertLog;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AttendanceAlertRaised;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AlertText;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\Rate;
use App\Services\Attendance\SessionClock;
use App\Services\Attendance\Streaks;
use App\Support\Homepage\PublicTenant;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Looks at attendance that was just saved and decides who has to be told. One
 * event is told once: the most serious thing that is true about it.
 *
 * @phpstan-import-type Alerts from AlertSettings
 *
 * @phpstan-type Alert array{type: string, key: string, count: int}
 */
class EvaluateAttendanceAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Alerts about the same kind of thing. */
    private const FAMILIES = [
        ['consecutive', 'absent', 'absent_today'],
        ['late', 'late_today'],
        ['leave_today'],
        ['left_early'],
    ];

    /** The office hears of these too; a single absence it sees on its dashboard. */
    private const FOR_OFFICE = ['absent', 'late', 'consecutive', 'low'];

    public int $tries = 4;

    /** @param list<int> $studentIds */
    public function __construct(
        private readonly int $tenantId,
        private readonly array $studentIds,
        private readonly string $date,
        private readonly string $session,
    ) {}

    public function handle(): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant !== null) {
            PublicTenant::run($tenant, fn () => $this->evaluate($tenant));
        }
    }

    private function evaluate(Tenant $tenant): void
    {
        $settings = app(AlertSettings::class)->all();
        $today = app(SessionClock::class)->today();
        $since = CarbonImmutable::parse($this->date)->subDays($settings['lookback_days'] - 1)->toDateString();
        // Filling in an old register is not news.
        if (! $settings['enabled'] || ! $tenant->isWritable() || $this->date < CarbonImmutable::parse($today)->subDays($settings['lookback_days'])->toDateString()) {
            return;
        }

        $records = Days::between(Attendance::query(), 'date', $this->date, $this->date)->where('session', $this->session)
            ->whereIn('student_id', $this->studentIds)->get()->keyBy('student_id');
        $counts = Days::between(Attendance::query(), 'date', $since, $this->date)->whereIn('student_id', $this->studentIds)->toBase()
            ->groupBy('student_id', 'status')->selectRaw('student_id, status, COUNT(*) as total')->get()->groupBy('student_id')
            ->map(fn ($rows): array => $rows->pluck('total', 'status')->map(fn (mixed $value): int => (int) $value)->all());
        $streaks = $settings['tell_consecutive'] ? Streaks::open($this->studentIds, $this->date) : [];
        $students = Student::query()->where('status', 'active')->whereKey($this->studentIds)->get()->keyBy('id');

        foreach ($records as $studentId => $record) {
            $student = $students->get($studentId);
            if ($student === null) {
                continue;
            }
            $counted = $counts->get($studentId, []);
            foreach ($this->findings($record, $settings, $counted, $streaks[$studentId] ?? null, $today) as $family) {
                $this->raise($tenant, $student, $family, $settings);
            }
        }
    }

    /**
     * What is true about this record, grouped by kind, the most serious first.
     *
     * @param  Alerts  $settings
     * @param  array<string, int>  $counts
     * @param  array{days: int, since: string, last: string}|null  $streak
     * @return list<list<Alert>>
     */
    private function findings(Attendance $record, array $settings, array $counts, ?array $streak, string $today): array
    {
        $isToday = $this->date === $today;
        [$absent, $late, $leave, $early, $low] = [[], [], [], [], []];

        if ($record->status === 'absent') {
            if ($streak !== null && $streak['days'] >= $settings['consecutive_threshold'] && $streak['last'] === $this->date) {
                $absent[] = ['type' => 'consecutive', 'key' => 'consecutive:'.$streak['since'], 'count' => $streak['days']];
            }
            if ($settings['tell_repeated'] && ($counts['absent'] ?? 0) >= $settings['absent_threshold']) {
                $absent[] = ['type' => 'absent', 'key' => 'absent:'.$this->date, 'count' => $counts['absent']];
            }
            if ($settings['tell_absent'] && $isToday) {
                $absent[] = ['type' => 'absent_today', 'key' => "absent_today:{$this->date}:{$this->session}", 'count' => 1];
            }
        }
        if ($record->status === 'late') {
            if ($settings['tell_repeated'] && ($counts['late'] ?? 0) >= $settings['late_threshold']) {
                $late[] = ['type' => 'late', 'key' => 'late:'.$this->date, 'count' => $counts['late']];
            }
            if ($settings['tell_late'] && $isToday) {
                $late[] = ['type' => 'late_today', 'key' => "late_today:{$this->date}:{$this->session}", 'count' => 1];
            }
        }
        // A whole day of leave is one message, not one for each session.
        if ($settings['tell_leave'] && $isToday && $record->status === 'leave') {
            $leave[] = ['type' => 'leave_today', 'key' => "leave_today:{$this->date}", 'count' => 1];
        }
        if ($settings['tell_early'] && $isToday && $record->check_out !== null && in_array($record->status, AttendanceSettings::ATTENDED, true)
            && app(SessionClock::class)->leavesEarly(app(AttendanceSettings::class)->session($this->session), $record->check_out)) {
            $early[] = ['type' => 'left_early', 'key' => "left_early:{$this->date}:{$this->session}", 'count' => 1];
        }
        $rate = Rate::here($counts);
        if ($settings['tell_low'] && $settings['low_percent'] !== null && $rate !== null && $rate < $settings['low_percent']
            && array_sum($counts) >= $settings['low_min_sessions']) {
            $low[] = ['type' => 'low', 'key' => 'low:'.substr($this->date, 0, 7), 'count' => (int) floor($rate)];
        }

        return array_values(array_filter([$absent, $late, $leave, $early, $low]));
    }

    /**
     * Records the first alert that is new, unless this event was already told.
     *
     * @param  list<Alert>  $alerts
     * @param  Alerts  $settings
     */
    private function raise(Tenant $tenant, Student $student, array $alerts, array $settings): void
    {
        $log = DB::transaction(function () use ($student, $alerts): ?AttendanceAlertLog {
            // Two evaluations of the same student wait for each other.
            Student::query()->whereKey($student->id)->lockForUpdate()->first();
            $family = collect(self::FAMILIES)->first(fn (array $types): bool => in_array($alerts[0]['type'], $types, true));
            if ($family !== null && Days::between(AttendanceAlertLog::query(), 'alert_date', $this->date, $this->date)->where('student_id', $student->id)
                ->where('session', $this->session)->whereIn('alert_type', $family)->exists()) {
                return null;
            }
            foreach ($alerts as $alert) {
                if (! AttendanceAlertLog::query()->where('student_id', $student->id)->where('event_key', $alert['key'])->exists()) {
                    return AttendanceAlertLog::query()->create([
                        'student_id' => $student->id, 'alert_type' => $alert['type'], 'event_key' => $alert['key'], 'alert_date' => $this->date,
                        'session' => $this->session, 'occurrences' => $alert['count'], 'status' => 'pending',
                    ]);
                }
            }

            return null;
        });
        if ($log === null) {
            return;
        }
        if (in_array($log->alert_type, self::FOR_OFFICE, true)) {
            $this->tellOffice($tenant, $student, $log, $settings['lookback_days']);
        }
        DeliverAttendanceAlert::dispatch($tenant->id, $log->id);
    }

    private function tellOffice(Tenant $tenant, Student $student, AttendanceAlertLog $log, int $days): void
    {
        $office = $tenant->users()->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN])->wherePivotNull('suspended_at')->get();
        if ($student->branch_id !== null) {
            $office = $office->concat($tenant->users()->wherePivot('role', Tenant::ROLE_BRANCH_ADMIN)
                ->wherePivot('branch_id', $student->branch_id)->wherePivotNull('suspended_at')->get());
        }
        $session = app(AttendanceSettings::class)->name($log->session);
        foreach ($office as $person) {
            /** @var User $person */
            $locale = (string) ($person->getAttribute('locale') ?: $tenant->default_locale ?: config('app.locale'));
            try {
                $person->notify(new AttendanceAlertRaised($tenant->id, AlertText::title($log->alert_type, $locale),
                    AlertText::message($log->alert_type, $student->name, $this->date, $session, $log->occurrences, $days, $locale),
                    "/admin/students/{$student->id}", (string) __('View student', [], $locale)));
            } catch (\Throwable $exception) {
                logger()->warning('Could not notify the office of an attendance alert.', [
                    'tenant_id' => $tenant->id, 'notification_user_id' => $person->id, 'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
