<?php

namespace App\Services\Attendance;

use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Estimate credited study time from the timetable and recorded attendance. */
class StudyHours
{
    public function __construct(private readonly AttendanceSettings $settings) {}

    private function minute(?string $time): ?float
    {
        if ($time === null || ! preg_match('/^(\d{2}):(\d{2})/', $time, $parts)) {
            return null;
        }

        return (int) $parts[1] * 60 + (int) $parts[2];
    }

    /**
     * Untimed sessions share the scheduled day's time span equally. A half day without an
     * explicit checkout earns half its session. Overlapping periods count once.
     *
     * @param  array<array{starts_at: string, ends_at: string}>  $slots
     * @param  array<array{session: string, status: string, check_in: string|null, check_out: string|null}>  $records
     * @param  array<array{key: string, starts: string|null, ends: string|null}>  $sessions
     */
    public function minutes(array $slots, array $records, array $sessions): float
    {
        $scheduled = [];
        foreach ($slots as $slot) {
            $start = $this->minute($slot['starts_at']);
            $end = $this->minute($slot['ends_at']);
            if ($start !== null && $end !== null && $end > $start) {
                $scheduled[] = [$start, $end];
            }
        }
        if ($scheduled === []) {
            return 0;
        }
        $first = min(array_column($scheduled, 0));
        $last = max(array_column($scheduled, 1));
        $intervals = [];
        $count = count($sessions);
        foreach ($records as $record) {
            if (! in_array($record['status'], AttendanceSettings::ATTENDED, true)) {
                continue;
            }
            $index = array_search($record['session'], array_column($sessions, 'key'), true);
            if ($record['session'] === AttendanceSettings::LEGACY) {
                [$start, $end] = [$first, $last];
            } elseif ($index === false || $count === 0) {
                continue;
            } else {
                $session = $sessions[$index];
                $start = $this->minute($session['starts']) ?? ($first + ($last - $first) * $index / $count);
                $end = $this->minute($session['ends']) ?? ($first + ($last - $first) * ($index + 1) / $count);
            }
            $checkIn = $this->minute($record['check_in']);
            $checkOut = $this->minute($record['check_out']);
            $start = max($start, $checkIn ?? $start);
            $end = min($end, $checkOut ?? $end);
            $weight = $record['status'] === 'half_day' && $checkOut === null ? 0.5 : 1.0;
            foreach ($scheduled as [$slotStart, $slotEnd]) {
                $a = max($start, $slotStart);
                $b = min($end, $slotEnd);
                if ($b > $a) {
                    $intervals[] = [$a, $b, $weight];
                }
            }
        }
        $points = [];
        foreach ($intervals as [$a, $b]) {
            $points[] = $a;
            $points[] = $b;
        }
        $points = array_values(array_unique($points));
        sort($points);
        $total = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $weight = 0.0;
            foreach ($intervals as [$a, $b, $part]) {
                if ($a <= $points[$i - 1] && $b >= $points[$i]) {
                    $weight = max($weight, $part);
                }
            }
            $total += ($points[$i] - $points[$i - 1]) * $weight;
        }

        return $total;
    }

    /** @return array{thisWeek: float, lastWeek: float, days: list<array<string, mixed>>} */
    public function weeks(Student $student, CarbonImmutable $start): array
    {
        $records = DB::table('attendances')->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)
            ->where('date', '>=', $start->subWeek()->toDateString())->where('date', '<', $start->addWeek()->toDateString())
            ->get(['date', 'class_id', 'section_id', 'session', 'status', 'check_in', 'check_out'])->groupBy(fn ($record) => substr((string) $record->date, 0, 10));
        $slots = DB::table('timetable_slots')->where('tenant_id', $student->tenant_id)
            ->whereIn('class_id', $records->flatten(1)->pluck('class_id')->unique())
            ->get(['class_id', 'section_id', 'weekday', 'starts_at', 'ends_at'])->groupBy('class_id');
        $days = [];
        $totals = [0.0, 0.0];
        $configuredSessions = $this->settings->all()['sessions'];
        for ($i = 0; $i < 7; $i++) {
            $day = $start->addDays($i);
            $hours = [];
            foreach ([$day, $day->subWeek()] as $week => $date) {
                $minutes = 0.0;
                foreach ($records->get($date->toDateString(), collect())->groupBy(fn ($r) => $r->class_id.':'.$r->section_id) as $group) {
                    $first = $group->first();
                    $daySlots = $slots->get($first->class_id, collect())->where('weekday', $date->dayOfWeek)
                        ->filter(fn ($slot) => $slot->section_id === null || (int) $slot->section_id === (int) $first->section_id);
                    $sessions = array_values(array_filter($configuredSessions, fn (array $session): bool => AttendanceSettings::takesPart($session, (int) $first->class_id, $first->section_id === null ? null : (int) $first->section_id)));
                    $minutes += $this->minutes($daySlots->map(fn ($s) => (array) $s)->all(), $group->map(fn ($r) => (array) $r)->all(), $sessions);
                }
                $totals[$week] += $minutes / 60;
                $hours[$week] = round($minutes / 60, 1);
            }
            $days[] = ['label' => $day->translatedFormat('D'), 'date' => $day->toDateString(), 'hours' => $hours[0], 'lastWeekHours' => $hours[1]];
        }

        return ['thisWeek' => round($totals[0], 1), 'lastWeek' => round($totals[1], 1), 'days' => $days];
    }
}
