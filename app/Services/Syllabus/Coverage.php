<?php

namespace App\Services\Syllabus;

use App\Models\SyllabusItem;
use App\Models\TeachingEntry;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Works out the progress of many tracks from their teaching entries, with the
 * same few queries for one class or for the whole madrasa.
 */
class Coverage
{
    /** New lessons on fewer days than this say nothing about the pace. */
    private const PACE_DAYS = 3;

    /** How many days back the pace is measured. */
    private const PACE_WINDOW = 56;

    /** @var array<int, Outline> Version id => outline. */
    private array $outlines = [];

    public function __construct(
        public readonly TeachingCalendar $calendar,
        private readonly SyllabusSettings $settings,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Collection<string, Track>  $tracks
     * @return array<string, Progress>
     */
    public function of(Collection $tracks, ?CarbonImmutable $asOf = null): array
    {
        if ($tracks->isEmpty()) {
            return [];
        }
        $asOf = TeachingCalendar::day($asOf ?? $this->context->today());
        $tolerance = $this->settings->all()['tolerance'];
        $this->calendar->load($tracks);
        $this->loadOutlines($tracks);

        $assignments = $tracks->map(fn (Track $track): int => $track->assignment->id)->unique()->values();
        $entries = $this->entries($tracks, $asOf);
        $work = TeachingEntry::query()->valid()->whereIn('assignment_id', $assignments)->where('taught_on', '<=', $asOf->endOfDay())
            ->toBase()->groupBy('assignment_id', 'section_id')
            ->selectRaw('assignment_id, section_id, MAX(taught_on) as last_on, COUNT(*) as lessons, SUM(COALESCE(periods, 0)) as periods, SUM(COALESCE(minutes, 0)) as minutes')
            ->get()->keyBy(fn (stdClass $row): string => $row->assignment_id.':'.(int) $row->section_id);

        return $tracks->map(fn (Track $track, string $key): Progress => $this->progress($track, $entries->get($key, collect()), $work->get($key), $asOf, $tolerance))->all();
    }

    /**
     * Average done and planned percent on each of these days, for a line chart.
     * The entries are read once for all days.
     *
     * @param  Collection<string, Track>  $tracks
     * @param  list<CarbonImmutable>  $days
     * @return list<array{date: string, actual: float|null, planned: float|null}>
     */
    public function timeline(Collection $tracks, array $days): array
    {
        $tracks = $tracks->filter(fn (Track $track): bool => $track->assignment->version_id !== null);
        if ($tracks->isEmpty() || $days === []) {
            return [];
        }
        $this->calendar->load($tracks);
        $this->loadOutlines($tracks);
        $entries = $this->entries($tracks, end($days));
        $average = fn (array $shares): ?float => $shares === [] ? null : Progress::percent(array_sum($shares) / count($shares));

        return array_map(function (CarbonImmutable $day) use ($tracks, $entries, $average): array {
            $actual = $planned = [];
            foreach ($tracks as $key => $track) {
                $known = $entries->get($key, collect())->filter(fn (stdClass $row): bool => substr((string) $row->taught_on, 0, 10) <= $day->toDateString());
                $topics = $this->taught($this->outlines[(int) $track->assignment->version_id]->topics(), $known);
                if ($topics === []) {
                    continue;
                }
                $weights = $this->weights($topics);
                $actual[] = $this->share($topics, $weights);
                $due = $this->plan($track, $topics, $weights, $track->startsOn(), $track->targetOn(), $day);
                if ($due !== null) {
                    $planned[] = $due;
                }
            }

            return ['date' => $day->toDateString(), 'actual' => $average($actual), 'planned' => $average($planned)];
        }, $days);
    }

    public function one(Track $track, ?CarbonImmutable $asOf = null): Progress
    {
        return $this->of(collect([$track->key() => $track]), $asOf)[$track->key()];
    }

    /** The outline a track follows, as loaded for it. */
    public function outline(Track $track): Outline
    {
        $this->loadOutlines(collect([$track->key() => $track]));

        return $this->outlines[(int) $track->assignment->version_id] ?? new Outline(collect());
    }

    /**
     * The entries that add to the coverage, by track.
     *
     * @param  Collection<string, Track>  $tracks
     * @return Collection<string, Collection<int, stdClass>>
     */
    private function entries(Collection $tracks, CarbonImmutable $until): Collection
    {
        return TeachingEntry::query()->valid()->whereIn('assignment_id', $tracks->map(fn (Track $track): int => $track->assignment->id)->unique()->values())
            ->where('taught_on', '<=', $until->endOfDay())->where('counts', true)
            ->orderBy('taught_on')->orderBy('id')->toBase()->get(['assignment_id', 'section_id', 'lineage', 'taught_on', 'from_quantity', 'to_quantity'])
            ->groupBy(fn (stdClass $row): string => $row->assignment_id.':'.(int) $row->section_id);
    }

    /** @param Collection<string, Track> $tracks */
    private function loadOutlines(Collection $tracks): void
    {
        $missing = array_diff(array_unique(array_filter($tracks->map(fn (Track $track): ?int => $track->assignment->version_id)->all())), array_keys($this->outlines));
        if ($missing === []) {
            return;
        }
        $items = SyllabusItem::query()->whereIn('version_id', $missing)->get()->groupBy('version_id');
        foreach ($missing as $versionId) {
            $this->outlines[$versionId] = new Outline($items->get($versionId, collect()));
        }
    }

    /** @param Collection<int, stdClass> $entries */
    private function progress(Track $track, Collection $entries, ?stdClass $work, CarbonImmutable $asOf, int $tolerance): Progress
    {
        $nodes = ($this->outlines[(int) $track->assignment->version_id] ?? null)?->topics() ?? [];
        $topics = $this->taught($nodes, $entries);
        $weights = $this->weights($topics);
        $start = $track->startsOn();
        $target = $track->targetOn();
        $due = $this->plan($track, $topics, $weights, $start, $target, $asOf);
        $share = $this->share($topics, $weights);
        $current = $this->current($topics);

        return new Progress(
            topics: $topics,
            totals: $this->totals($topics),
            share: $share,
            dueShare: $due,
            status: $this->status($topics, $share, $due, $start, $target, $asOf, $tolerance),
            current: $current,
            lastCompleted: $this->lastCompleted($topics),
            next: $this->next($topics, $current),
            startsOn: $start,
            targetOn: $target,
            estimatedOn: $this->estimate($track, $nodes, $entries, $weights, $share, $asOf),
            lastTaughtOn: $work === null ? null : TeachingCalendar::day((string) $work->last_on),
            lessons: (int) ($work->lessons ?? 0),
            periods: (int) ($work->periods ?? 0),
            minutes: (int) ($work->minutes ?? 0),
        );
    }

    /**
     * @param  list<OutlineNode>  $nodes
     * @param  Collection<int, stdClass>  $entries
     * @return list<TopicState>
     */
    private function taught(array $nodes, Collection $entries): array
    {
        $states = [];
        foreach ($nodes as $node) {
            $states[$node->item->lineage] = new TopicState($node, max(0.01, $node->item->quantity));
        }
        foreach ($entries as $entry) {
            // A topic that a later version dropped keeps its entries but is not part of this outline.
            ($states[$entry->lineage] ?? null)?->add((float) $entry->from_quantity, (float) $entry->to_quantity, TeachingCalendar::day((string) $entry->taught_on));
        }

        return array_values($states);
    }

    /**
     * How much each topic weighs in the whole. Quantities of one unit can be
     * added up; pages and ayat cannot, so then every topic weighs the same.
     *
     * @param  list<TopicState>  $topics
     * @return list<float>
     */
    private function weights(array $topics): array
    {
        $units = array_unique(array_map(fn (TopicState $topic): string => $topic->node->item->measure.'|'.$topic->node->item->unit_label, $topics));
        $total = array_sum(array_map(fn (TopicState $topic): float => $topic->quantity, $topics));

        return array_map(fn (TopicState $topic): float => count($units) === 1 ? $topic->quantity / $total : 1 / count($topics), $topics);
    }

    /**
     * @param  list<TopicState>  $topics
     * @param  list<float>  $weights
     */
    private function share(array $topics, array $weights): float
    {
        if ($topics === [] || array_filter($topics, fn (TopicState $topic): bool => ! $topic->isComplete()) === []) {
            return $topics === [] ? 0.0 : 1.0;
        }

        return min(0.9999, array_sum(array_map(fn (TopicState $topic, float $weight): float => $topic->share() * $weight, $topics, $weights)));
    }

    /**
     * Writes on each topic how much of it is due, and returns the same for the
     * whole. Topics without dates share the period of the syllabus in order.
     *
     * @param  list<TopicState>  $topics
     * @param  list<float>  $weights
     */
    private function plan(Track $track, array $topics, array $weights, ?CarbonImmutable $start, ?CarbonImmutable $target, CarbonImmutable $asOf): ?float
    {
        $dated = fn (TopicState $topic): bool => $topic->node->from !== null || $topic->node->to !== null;
        $open = array_sum(array_map(fn (TopicState $topic, float $weight): float => $dated($topic) ? 0.0 : $weight, $topics, $weights));
        $period = $start !== null && $target !== null ? $this->elapsed($track, $start, $target, $asOf) : null;
        if ($topics === [] || ($period === null && $open >= 0.9999)) {
            return null;
        }

        $sum = 0.0;
        $before = 0.0;
        foreach ($topics as $index => $topic) {
            if ($dated($topic)) {
                $from = $topic->node->from ?? $topic->node->to;
                $topic->due = $this->elapsed($track, $from, $topic->node->to ?? $from, $asOf);
            } elseif ($period !== null) {
                $topic->due = round(max(0.0, min(1.0, ($period * $open - $before) / $weights[$index])), 6);
                $before += $weights[$index];
            }
            $sum += ($topic->due ?? 0.0) * $weights[$index];
        }

        return min(1.0, round($sum, 6));
    }

    /** 0 to 1: how much of the teaching days between two dates is over at the end of this day. */
    private function elapsed(Track $track, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf): float
    {
        if ($asOf->lessThan($from)) {
            return 0.0;
        }
        if ($asOf->greaterThanOrEqualTo($to)) {
            return 1.0;
        }
        $total = $this->calendar->count($track, $from, $to);

        return $total === 0 ? 0.0 : $this->calendar->count($track, $from, $asOf) / $total;
    }

    /** @param list<TopicState> $topics */
    private function status(array $topics, float $share, ?float $due, ?CarbonImmutable $start, ?CarbonImmutable $target, CarbonImmutable $asOf, int $tolerance): string
    {
        if ($topics === []) {
            return 'not_ready';
        }
        if ($share >= 1.0) {
            return 'completed';
        }
        if ($share <= 0.0 && $start !== null && $asOf->lessThan($start)) {
            return 'not_started';
        }
        if ($due === null) {
            return 'no_dates';
        }
        $difference = ($share - $due) * 100;

        return match (true) {
            // The target date is over and something is still missing.
            $target !== null && $asOf->greaterThan($target), $difference <= -max(0.1, $tolerance) => 'behind',
            $difference >= max(0.1, $tolerance) => 'ahead',
            default => 'on_track',
        };
    }

    /**
     * The unfinished topic taught last.
     *
     * @param  list<TopicState>  $topics
     */
    private function current(array $topics): ?TopicState
    {
        $current = null;
        foreach ($topics as $topic) {
            if ($topic->status() === 'partial' && ($current === null || $topic->lastOn?->greaterThan($current->lastOn))) {
                $current = $topic;
            }
        }

        return $current;
    }

    /** @param list<TopicState> $topics */
    private function lastCompleted(array $topics): ?TopicState
    {
        $last = null;
        foreach ($topics as $topic) {
            if ($topic->isComplete() && ($last === null || $topic->completedOn?->greaterThanOrEqualTo($last->completedOn))) {
                $last = $topic;
            }
        }

        return $last;
    }

    /**
     * The first unfinished topic in order whose prerequisite is done, leaving
     * out the one in progress.
     *
     * @param  list<TopicState>  $topics
     */
    private function next(array $topics, ?TopicState $current): ?TopicState
    {
        $open = array_filter($topics, fn (TopicState $topic): bool => ! $topic->isComplete());
        $openIds = array_map(fn (TopicState $topic): int => $topic->node->item->id, $open);
        $waiting = null;
        foreach ($open as $topic) {
            if ($topic === $current) {
                continue;
            }
            $needs = $topic->node->item->prerequisite_id;
            if ($needs === null || ! in_array($needs, $openIds, true) || $needs === $current?->node->item->id) {
                return $topic;
            }
            $waiting ??= $topic;
        }

        return $waiting;
    }

    /**
     * @param  list<TopicState>  $topics
     * @return list<array{measure: string, unit_label: string|null, planned: float, done: float, remaining: float}>
     */
    private function totals(array $topics): array
    {
        $totals = [];
        foreach ($topics as $topic) {
            $item = $topic->node->item;
            $unit = $item->measure.'|'.$item->unit_label;
            $total = $totals[$unit] ?? ['measure' => $item->measure, 'unit_label' => $item->unit_label, 'planned' => 0.0, 'done' => 0.0, 'remaining' => 0.0];
            $totals[$unit] = [
                ...$total,
                'planned' => round($total['planned'] + $topic->quantity, 2),
                'done' => round($total['done'] + $topic->done, 2),
                'remaining' => round($total['remaining'] + $topic->remaining(), 2),
            ];
        }

        return array_values($totals);
    }

    /**
     * @param  list<OutlineNode>  $nodes
     * @param  Collection<int, stdClass>  $entries
     * @param  list<float>  $weights
     */
    private function estimate(Track $track, array $nodes, Collection $entries, array $weights, float $share, CarbonImmutable $asOf): ?CarbonImmutable
    {
        if ($share <= 0.0 || $share >= 1.0) {
            return null;
        }
        $window = $asOf->subDays(self::PACE_WINDOW);
        $recent = $entries->filter(fn (stdClass $row): bool => TeachingCalendar::day((string) $row->taught_on)->greaterThan($window));
        $days = $recent->map(fn (stdClass $row): string => substr((string) $row->taught_on, 0, 10))->unique();
        if ($days->count() < self::PACE_DAYS) {
            return null;
        }
        $first = TeachingCalendar::day((string) $days->first());
        $earlier = $this->share($this->taught($nodes, $entries->diffKeys($recent)), $weights);
        $worked = max($days->count(), $this->calendar->count($track, $first, $asOf));
        $gained = $share - $earlier;

        return $gained <= 0.0 ? null : $this->calendar->after($track, $asOf, (int) ceil((1 - $share) / ($gained / $worked)));
    }
}
