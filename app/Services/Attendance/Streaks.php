<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use Carbon\CarbonImmutable;

/**
 * Days missed one after the other. A day counts when every marked session of it
 * was "absent". Any other marked day ends the row; a day without records does not.
 */
class Streaks
{
    /** Looking further back than this says nothing new and costs a lot. */
    private const DAYS = 120;

    /**
     * The row that is still open on the given day.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{days: int, since: string, last: string}>
     */
    public static function open(array $studentIds, string $until): array
    {
        $streaks = [];
        $from = CarbonImmutable::parse($until)->subDays(self::DAYS)->toDateString();
        foreach (array_chunk($studentIds, 500) as $ids) {
            $days = Days::between(Attendance::query(), 'date', $from, $until)->whereIn('student_id', $ids)->toBase()
                ->selectRaw("student_id, date, COUNT(*) as marked, SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent")
                ->groupBy('student_id', 'date')->orderBy('student_id')->orderByDesc('date')->get();
            $ended = [];
            foreach ($days as $day) {
                $id = (int) $day->student_id;
                if (isset($ended[$id])) {
                    continue;
                }
                if ((int) $day->marked !== (int) $day->absent) {
                    $ended[$id] = true;

                    continue;
                }
                $date = substr((string) $day->date, 0, 10);
                $streaks[$id] = ['days' => ($streaks[$id]['days'] ?? 0) + 1, 'since' => $date, 'last' => $streaks[$id]['last'] ?? $date];
            }
        }

        return $streaks;
    }
}
