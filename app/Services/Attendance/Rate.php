<?php

namespace App\Services\Attendance;

/**
 * The one way attendance is worked out in percent. A late student was there, a
 * half day is half, and a student nobody marked is not counted at all. Whether
 * leave counts as time missed is for the madrasa to say.
 */
class Rate
{
    /** @param array<string, int|string|null> $counts Status => how many. */
    public static function of(array $counts, bool $leaveCounts = true): ?float
    {
        $of = fn (string $status): int => (int) ($counts[$status] ?? 0);
        $base = $of('present') + $of('late') + $of('half_day') + $of('absent')
            + ($leaveCounts ? $of('leave') + $of('excused') : 0);

        return $base === 0 ? null : round(($of('present') + $of('late') + $of('half_day') / 2) / $base * 100, 1);
    }

    /** @param array<string, int|string|null> $counts The same with the setting of the open madrasa. */
    public static function here(array $counts): ?float
    {
        return self::of($counts, app(AttendanceSettings::class)->all()['leave_in_percentage']);
    }
}
