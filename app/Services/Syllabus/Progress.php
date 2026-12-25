<?php

namespace App\Services\Syllabus;

use Carbon\CarbonImmutable;

/** What the records say about one track on one day. Worked out, never stored. */
final readonly class Progress
{
    /** In the order a list shows them: what needs attention first. */
    public const STATUSES = ['behind', 'on_track', 'ahead', 'completed', 'not_started', 'no_dates', 'not_ready'];

    /**
     * @param  list<TopicState>  $topics
     * @param  list<array{measure: string, unit_label: string|null, planned: float, done: float, remaining: float}>  $totals  One line for each unit in use.
     * @param  float  $share  0 to 1.
     * @param  float|null  $dueShare  What the plan expects. Null when it has no dates.
     * @param  CarbonImmutable|null  $estimatedOn  A guess from the recent pace, never a promise.
     */
    public function __construct(
        public array $topics,
        public array $totals,
        public float $share,
        public ?float $dueShare,
        public string $status,
        public ?TopicState $current,
        public ?TopicState $lastCompleted,
        public ?TopicState $next,
        public ?CarbonImmutable $startsOn,
        public ?CarbonImmutable $targetOn,
        public ?CarbonImmutable $estimatedOn,
        public ?CarbonImmutable $lastTaughtOn,
        public int $lessons,
        public int $periods,
        public int $minutes,
    ) {}

    /** One decimal, and 100 only when everything is done. */
    public static function percent(float $share): float
    {
        return $share >= 1.0 ? 100.0 : min(99.9, round($share * 100, 1));
    }

    public function done(): float
    {
        return self::percent($this->share);
    }

    public function planned(): ?float
    {
        return $this->dueShare === null ? null : self::percent($this->dueShare);
    }

    /** Percent points before (+) or after (−) the plan. */
    public function difference(): ?float
    {
        return $this->dueShare === null ? null : round($this->done() - (float) $this->planned(), 1);
    }

    public function completedTopics(): int
    {
        return count(array_filter($this->topics, fn (TopicState $topic): bool => $topic->isComplete()));
    }

    /** @return list<TopicState> */
    public function late(): array
    {
        return array_values(array_filter($this->topics, fn (TopicState $topic): bool => $topic->isLate()));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $topic = fn (?TopicState $state): ?array => $state === null ? null : [
            'id' => $state->node->item->id, 'title' => $state->node->item->title, 'path' => $state->node->path, 'percent' => self::percent($state->share()),
            'planned_from' => $state->node->from?->toDateString(), 'planned_to' => $state->node->to?->toDateString(),
        ];
        $completed = $this->completedTopics();

        return [
            'percent' => $this->done(),
            'planned_percent' => $this->planned(),
            'difference' => $this->difference(),
            'status' => $this->status,
            'totals' => $this->totals,
            'topics' => ['total' => count($this->topics), 'completed' => $completed, 'remaining' => count($this->topics) - $completed, 'late' => count($this->late())],
            'current' => $topic($this->current),
            'last_completed' => $topic($this->lastCompleted),
            'next' => $topic($this->next),
            'starts_on' => $this->startsOn?->toDateString(),
            'target_on' => $this->targetOn?->toDateString(),
            'estimated_on' => $this->estimatedOn?->toDateString(),
            'last_taught_on' => $this->lastTaughtOn?->toDateString(),
            'lessons' => $this->lessons,
            'periods' => $this->periods,
            'minutes' => $this->minutes,
        ];
    }
}
