<?php

namespace App\Services\Syllabus;

use App\Models\TeachingHoliday;
use App\Models\TimetableSlot;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use stdClass;

/**
 * On which days a subject is taught: the weekdays of its timetable, or else the
 * madrasa's working days, without the holidays. Nothing here assumes a lesson
 * on every day of the calendar.
 */
class TeachingCalendar
{
    /** @var array<string, array<int, int>> Track key => weekday => periods. */
    private array $periods = [];

    /** @var array<string, bool> Track key => whether its days come from the timetable. */
    private array $timetabled = [];

    /** @var list<array{branch: int|null, from: int, to: int, name: string}>|null */
    private ?array $holidays = null;

    /** @var array<int|string, array<int, string>> Branch => day number => name. */
    private array $days = [];

    /** @var array<string, int> */
    private array $counted = [];

    public function __construct(private readonly SyllabusSettings $settings) {}

    /** The same calendar day without a time zone, so that today and stored dates can be compared. */
    public static function day(CarbonInterface|string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day instanceof CarbonInterface ? $day->toDateString() : $day)->startOfDay();
    }

    /** @param Collection<string, Track> $tracks */
    public function load(Collection $tracks): void
    {
        $this->periods = $this->timetabled = $this->days = $this->counted = [];
        $this->holidays = null;
        $working = array_fill_keys($this->settings->all()['working_days'], 1);
        $slots = $tracks->isEmpty() ? collect() : TimetableSlot::query()
            ->whereIn('class_id', $tracks->map(fn (Track $track): int => $track->assignment->class_id)->unique()->values())
            ->whereIn('subject_id', $tracks->map(fn (Track $track): int => $track->assignment->subject_id)->unique()->values())
            ->toBase()->get(['class_id', 'section_id', 'subject_id', 'weekday', 'starts_at'])
            ->groupBy(fn (stdClass $slot): string => $slot->class_id.':'.$slot->subject_id);

        foreach ($tracks as $key => $track) {
            $own = $slots->get($track->assignment->class_id.':'.$track->assignment->subject_id, collect())
                ->filter(fn (stdClass $slot): bool => $track->section === null || $slot->section_id === null || (int) $slot->section_id === $track->section->id);
            // Two sections taught at the same time are one period for the class.
            $periods = $own->groupBy('weekday')->map(fn (Collection $day): int => $day->unique('starts_at')->count())->all();
            $this->periods[$key] = $periods === [] ? $working : $periods;
            $this->timetabled[$key] = $periods !== [];
        }
    }

    public function hasTimetable(Track $track): bool
    {
        return $this->timetabled[$track->key()] ?? false;
    }

    /** @return array<int, int> Weekday => periods. */
    public function week(Track $track): array
    {
        if (! isset($this->periods[$track->key()])) {
            $this->load(collect([$track->key() => $track]));
        }

        return $this->periods[$track->key()];
    }

    public function isTeachingDay(Track $track, CarbonImmutable $day): bool
    {
        return isset($this->week($track)[$day->dayOfWeek]) && $this->holiday($track->branchId(), $day) === null;
    }

    public function periodsOn(Track $track, CarbonImmutable $day): int
    {
        return $this->isTeachingDay($track, $day) ? $this->week($track)[$day->dayOfWeek] : 0;
    }

    /** The name of the holiday on this day, if it is one. */
    public function holiday(?int $branchId, CarbonImmutable $day): ?string
    {
        return $this->holidaysOf($branchId)[self::number($day)] ?? null;
    }

    /** Teaching days from one day to another, both included. */
    public function count(Track $track, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $start = self::number($from);
        $end = self::number($to);
        if ($end < $start) {
            return 0;
        }
        $week = array_keys($this->week($track));
        sort($week);
        $key = implode(',', $week)."|{$track->branchId()}|{$start}|{$end}";

        return $this->counted[$key] ??= $this->countDays($week, $track->branchId(), $start, $end);
    }

    /** @return list<CarbonImmutable> */
    public function days(Track $track, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];
        $last = self::day($to);
        for ($day = self::day($from); $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            if ($this->isTeachingDay($track, $day)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * The madrasa's working days between two dates, for a syllabus that no
     * class follows yet.
     *
     * @return list<CarbonImmutable>
     */
    public function workingDays(?int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $week = $this->settings->all()['working_days'];
        $days = [];
        $last = self::day($to);
        for ($day = self::day($from); $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            if (in_array($day->dayOfWeek, $week, true) && $this->holiday($branchId, $day) === null) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /** The day on which this many teaching days after the given one are over. Null beyond two years. */
    public function after(Track $track, CarbonImmutable $day, int $teachingDays): ?CarbonImmutable
    {
        for ($i = 0; $teachingDays > 0; $i++) {
            if ($i >= 730) {
                return null;
            }
            $day = $day->addDay();
            $teachingDays -= $this->isTeachingDay($track, $day) ? 1 : 0;
        }

        return $day;
    }

    /** @param list<int> $week */
    private function countDays(array $week, ?int $branchId, int $start, int $end): int
    {
        $length = $end - $start + 1;
        $count = intdiv($length, 7) * count($week);
        for ($day = $end - ($length % 7) + 1; $day <= $end; $day++) {
            $count += in_array(self::weekday($day), $week, true) ? 1 : 0;
        }
        foreach (array_keys($this->holidaysOf($branchId)) as $day) {
            $count -= $day >= $start && $day <= $end && in_array(self::weekday($day), $week, true) ? 1 : 0;
        }

        return $count;
    }

    /** @return array<int, string> Day number => name, for the madrasa and this branch. */
    private function holidaysOf(?int $branchId): array
    {
        $this->holidays ??= array_values(TeachingHoliday::query()->orderBy('starts_on')->get()->map(fn (TeachingHoliday $holiday): array => [
            'branch' => $holiday->branch_id, 'from' => self::number($holiday->starts_on), 'to' => self::number($holiday->ends_on), 'name' => $holiday->name,
        ])->all());

        if (! isset($this->days[(string) $branchId])) {
            $days = [];
            foreach ($this->holidays as $holiday) {
                if ($holiday['branch'] === null || $holiday['branch'] === $branchId) {
                    for ($day = $holiday['from']; $day <= $holiday['to']; $day++) {
                        $days[$day] ??= $holiday['name'];
                    }
                }
            }
            $this->days[(string) $branchId] = $days;
        }

        return $this->days[(string) $branchId];
    }

    /** Days since 1970-01-01, whatever the time zone of the date. */
    private static function number(CarbonImmutable $day): int
    {
        return intdiv((int) gmmktime(0, 0, 0, $day->month, $day->day, $day->year), 86400);
    }

    /** 1970-01-01 was a Thursday. */
    private static function weekday(int $number): int
    {
        return ($number + 4) % 7;
    }
}
