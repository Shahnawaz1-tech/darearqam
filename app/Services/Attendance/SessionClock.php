<?php

namespace App\Services\Attendance;

use App\Services\Syllabus\TeachingCalendar;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * The hours of the sessions, on the clock of the madrasa: which one runs now,
 * who is late, who leaves early, and which days are off.
 *
 * @phpstan-import-type DaySession from AttendanceSettings
 */
class SessionClock
{
    public function __construct(
        private readonly AttendanceSettings $settings,
        private readonly TenantContext $context,
        private readonly TeachingCalendar $calendar,
    ) {}

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->context->current()?->timezone ?: 'Asia/Karachi');
    }

    public function today(): string
    {
        return $this->now()->toDateString();
    }

    /**
     * The session that runs now, or else the next one, or else the last one of
     * the day. Sessions without hours share the day evenly.
     *
     * @return DaySession|null
     */
    public function current(?int $classId = null, ?int $sectionId = null): ?array
    {
        $sessions = $this->settings->sessions($classId, $sectionId);
        if ($sessions === []) {
            return null;
        }
        $now = $this->now();
        $timed = array_values(array_filter($sessions, fn (array $session): bool => $session['starts'] !== null && $session['ends'] !== null));
        if ($timed === []) {
            return $sessions[intdiv($now->hour * count($sessions), 24)];
        }
        usort($timed, fn (array $one, array $two): int => $one['starts'] <=> $two['starts']);
        foreach ($timed as $session) {
            if ($now->format('H:i') <= $session['ends']) {
                return $session;
            }
        }

        return $timed[count($timed) - 1];
    }

    /**
     * Whether cards may be scanned for a session of today.
     *
     * @param  DaySession  $session
     * @return 'open'|'early'|'closed'
     */
    public function state(array $session): string
    {
        $now = $this->now();
        if ($session['starts'] !== null && $now->lessThan($this->at($now, $session['starts'])->subMinutes($this->settings->all()['open_before']))) {
            return 'early';
        }

        return $session['ends'] !== null && $now->greaterThan($this->at($now, $session['ends'])) ? 'closed' : 'open';
    }

    /**
     * What an arrival at this time counts as.
     *
     * @param  DaySession|null  $session
     * @return 'present'|'late'|'half_day'
     */
    public function arrival(?array $session, string $time): string
    {
        if ($session === null || $session['starts'] === null) {
            return 'present';
        }
        $rules = $this->settings->all();
        $minutes = self::minutes($time) - self::minutes($session['starts']);

        return match (true) {
            $rules['half_day_after'] !== null && $minutes > $rules['half_day_after'] => 'half_day',
            $minutes > $rules['late_after'] => 'late',
            default => 'present',
        };
    }

    /**
     * Whether leaving at this time is leaving early.
     *
     * @param  DaySession|null  $session
     */
    public function leavesEarly(?array $session, string $time): bool
    {
        return $session !== null && $session['ends'] !== null
            && self::minutes($session['ends']) - self::minutes($time) > $this->settings->all()['early_leave'];
    }

    /**
     * The status after leaving: a half day when the madrasa counts it so.
     *
     * @param  DaySession|null  $session
     */
    public function departure(?array $session, string $time, string $status): string
    {
        $limit = $this->settings->all()['half_day_before'];

        return $limit !== null && $session !== null && $session['ends'] !== null && in_array($status, ['present', 'late'], true)
            && self::minutes($session['ends']) - self::minutes($time) > $limit ? 'half_day' : $status;
    }

    /** The name of the holiday, "" for the weekly day off, or null on a working day. */
    public function dayOff(string $date, ?int $branchId = null): ?string
    {
        $day = TeachingCalendar::day($date);

        return $this->calendar->holiday($branchId, $day)
            ?? (in_array($day->dayOfWeek, $this->settings->all()['working_days'], true) ? null : '');
    }

    /** Whether the time to hand in the register of a session has passed. */
    public function isOverdue(string $date, string $session): bool
    {
        $limit = $this->settings->all()['submit_by'];
        $starts = $this->settings->session($session)['starts'] ?? null;
        $now = $this->now();

        return $limit !== null && $starts !== null
            && $now->greaterThan($this->at(CarbonImmutable::parse($date, $now->timezone), $starts)->addMinutes($limit));
    }

    /**
     * When teachers are asked for the register of a session: at its own time, or
     * so many minutes after it starts. Null for a session without a time.
     *
     * @param  DaySession  $session
     */
    public function remindAt(array $session): ?string
    {
        return $session['remind_at'] ?? ($session['starts'] === null ? null
            : CarbonImmutable::parse($session['starts'])->addMinutes($this->settings->all()['remind_after'])->format('H:i'));
    }

    /**
     * Whether a register should have been in by now: the madrasa's own limit, or
     * else the end of the session.
     */
    public function isMissing(string $date, string $session): bool
    {
        $hours = $this->settings->session($session);
        $limit = $this->settings->all()['submit_by'];
        if ($limit !== null && ($hours['starts'] ?? null) !== null) {
            return $this->isOverdue($date, $session);
        }
        $ends = $hours['ends'] ?? null;
        $now = $this->now();

        return $ends !== null && $now->greaterThan($this->at(CarbonImmutable::parse($date, $now->timezone), $ends));
    }

    private function at(CarbonImmutable $day, string $time): CarbonImmutable
    {
        return $day->setTimeFromTimeString($time);
    }

    /** Minutes since midnight of "08:30" or "08:30:00". */
    private static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }
}
