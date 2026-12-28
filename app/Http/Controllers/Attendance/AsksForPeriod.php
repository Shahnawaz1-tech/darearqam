<?php

namespace App\Http\Controllers\Attendance;

use App\Services\Attendance\ParentReports;
use App\Services\Attendance\SessionClock;
use Illuminate\Http\Request;

/** The time a report is about: a week, a month, a year, or from one day to another. */
trait AsksForPeriod
{
    /** @return array{kind: 'week'|'month'|'year'|'custom', from: string, to: string} Never one that has not begun. */
    private function period(Request $request, ParentReports $reports, string $usual = 'week'): array
    {
        $today = app(SessionClock::class)->today();
        $day = function (string $key) use ($request): ?string {
            $value = $request->input($key);

            return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $value : null;
        };
        $kind = $request->input('kind');
        $kind = is_string($kind) && isset(ParentReports::KINDS[$kind]) ? $kind : $usual;

        return $reports->period($kind, min($day('from') ?? $today, $today), min($day('to') ?? $today, $today));
    }
}
