<?php

namespace App\Services\Syllabus;

use Carbon\CarbonImmutable;

/** How far one topic of a track is. */
final class TopicState
{
    /** @var list<array{0: float, 1: float}> The parts taught, joined and in order. */
    public array $parts = [];

    public float $done = 0.0;

    /** 0 to 1: how much of it the plan expects by the day asked for. Null without a plan. */
    public ?float $due = null;

    public ?CarbonImmutable $lastOn = null;

    public ?CarbonImmutable $completedOn = null;

    public function __construct(public readonly OutlineNode $node, public readonly float $quantity) {}

    /** Adds a taught part. What was taught before is not counted again. */
    public function add(float $from, float $to, CarbonImmutable $on): void
    {
        $from = max(0.0, $from);
        $to = min($this->quantity, $to);
        $wasComplete = $this->isComplete();
        if ($to > $from) {
            $this->parts[] = [$from, $to];
            $this->parts = self::join($this->parts);
            $this->done = round(array_sum(array_map(fn (array $part): float => $part[1] - $part[0], $this->parts)), 2);
        }
        $this->lastOn = $on;
        if (! $wasComplete && $this->isComplete()) {
            $this->completedOn = $on;
        }
    }

    public function isComplete(): bool
    {
        return $this->done >= $this->quantity - 0.004;
    }

    public function remaining(): float
    {
        return $this->isComplete() ? 0.0 : round($this->quantity - $this->done, 2);
    }

    public function share(): float
    {
        return $this->isComplete() ? 1.0 : $this->done / $this->quantity;
    }

    public function status(): string
    {
        return $this->isComplete() ? 'completed' : ($this->done > 0 ? 'partial' : 'pending');
    }

    /** The plan says it should be finished, and it is not. */
    public function isLate(): bool
    {
        return $this->due !== null && $this->due >= 1.0 && ! $this->isComplete();
    }

    /** How much is done before the first part that is missing. */
    public function nextFrom(): float
    {
        return $this->parts !== [] && $this->parts[0][0] <= 0.004 ? $this->parts[0][1] : 0.0;
    }

    /** Whether this part was already taught, fully or partly. */
    public function overlaps(float $from, float $to): bool
    {
        foreach ($this->parts as [$start, $end]) {
            if ($from < $end - 0.004 && $to > $start + 0.004) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $parts
     * @return list<array{0: float, 1: float}>
     */
    private static function join(array $parts): array
    {
        usort($parts, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $joined = [];
        foreach ($parts as $part) {
            $before = array_pop($joined);
            if ($before !== null && $part[0] <= $before[1] + 0.004) {
                $joined[] = [$before[0], max($before[1], $part[1])];
            } else {
                array_push($joined, ...array_filter([$before, $part]));
            }
        }

        return $joined;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $item = $this->node->item;

        return [
            'id' => $item->id,
            'number' => $this->node->number,
            'title' => $item->title,
            'path' => $this->node->path,
            'measure' => $item->measure,
            'unit_label' => $item->unit_label,
            'quantity' => $this->quantity,
            'first_unit' => $item->first_unit,
            'done' => $this->done,
            'remaining' => $this->remaining(),
            'next_from' => $this->nextFrom(),
            'percent' => Progress::percent($this->share()),
            'status' => $this->status(),
            'is_late' => $this->isLate(),
            'planned_from' => $this->node->from?->toDateString(),
            'planned_to' => $this->node->to?->toDateString(),
            'periods' => $item->periods,
            'last_on' => $this->lastOn?->toDateString(),
            'completed_on' => $this->completedOn?->toDateString(),
        ];
    }
}
