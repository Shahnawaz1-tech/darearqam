<?php

namespace App\Services\Syllabus;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The tracks someone sees for their filters, each with its progress and teachers. */
final class Board
{
    /**
     * @param  Collection<string, Track>  $tracks
     * @param  array<string, Progress>  $progress
     * @param  array<string, list<int>>  $teachers
     * @param  array<int, string>  $names
     */
    public function __construct(
        public readonly Collection $tracks,
        public readonly array $progress,
        public readonly array $teachers,
        public readonly array $names,
    ) {}

    /** @return list<string> */
    public function teacherNames(string $key): array
    {
        return array_values(array_filter(array_map(fn (int $id): ?string => $this->names[$id] ?? null, $this->teachers[$key] ?? [])));
    }

    /** @return array<string, mixed> */
    public function row(string $key): array
    {
        return [...$this->tracks[$key]->toArray(), ...$this->progress[$key]->toArray(), 'teachers' => $this->teacherNames($key)];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return array_values($this->tracks->keys()->map(fn (string $key): array => $this->row($key))->all());
    }

    /**
     * The same tracks in groups: by class, subject or teacher.
     *
     * @param  callable(Track, string): list<string|int>  $by  One track can be in several groups, as with two teachers.
     * @return array<string|int, array{keys: list<string>, percent: float|null, planned: float|null, difference: float|null, status: string, statuses: array<string, int>, topics: array{total: int, completed: int, remaining: int, late: int}}>
     */
    public function groups(callable $by): array
    {
        $groups = [];
        foreach ($this->tracks as $key => $track) {
            foreach ($by($track, $key) as $group) {
                $groups[$group][] = $key;
            }
        }

        return array_map(fn (array $keys): array => $this->summary($keys), $groups);
    }

    /**
     * Several syllabi together. Their units differ, so each weighs the same.
     *
     * @param  list<string>|null  $keys
     * @return array{keys: list<string>, percent: float|null, planned: float|null, difference: float|null, status: string, statuses: array<string, int>, topics: array{total: int, completed: int, remaining: int, late: int}}
     */
    public function summary(?array $keys = null): array
    {
        $keys ??= array_values($this->tracks->keys()->all());
        $statuses = array_fill_keys(Progress::STATUSES, 0);
        $topics = ['total' => 0, 'completed' => 0, 'remaining' => 0, 'late' => 0];
        $done = $due = $comparable = [];
        foreach ($keys as $key) {
            $progress = $this->progress[$key];
            $statuses[$progress->status]++;
            if ($progress->status === 'not_ready') {
                continue;
            }
            $completed = $progress->completedTopics();
            $topics = [
                'total' => $topics['total'] + count($progress->topics), 'completed' => $topics['completed'] + $completed,
                'remaining' => $topics['remaining'] + count($progress->topics) - $completed, 'late' => $topics['late'] + count($progress->late()),
            ];
            $done[] = $progress->share;
            if ($progress->dueShare !== null) {
                $due[] = $progress->dueShare;
                $comparable[] = $progress->share;
            }
        }
        $average = fn (array $shares): ?float => $shares === [] ? null : Progress::percent(array_sum($shares) / count($shares));

        return [
            'keys' => $keys,
            'percent' => $average($done),
            'planned' => $average($due),
            // Only syllabi with a plan can be before or after it.
            'difference' => $due === [] ? null : round((float) $average($comparable) - (float) $average($due), 1),
            'status' => $this->worst($statuses),
            'statuses' => $statuses,
            'topics' => $topics,
        ];
    }

    /** @param array<string, int> $statuses */
    private function worst(array $statuses): string
    {
        $present = array_keys(array_filter($statuses));

        return match (true) {
            in_array('behind', $present, true) => 'behind',
            $present === ['completed'] => 'completed',
            in_array('on_track', $present, true) => 'on_track',
            in_array('ahead', $present, true) => 'ahead',
            in_array('completed', $present, true) => 'on_track',
            default => $present[0] ?? 'not_ready',
        };
    }

    /** @param Collection<string, Track> $tracks */
    public static function make(Collection $tracks, Coverage $coverage, TeachingRights $rights, ?CarbonImmutable $asOf = null, string $status = ''): self
    {
        $progress = $coverage->of($tracks, $asOf);
        if ($status !== '') {
            $tracks = $tracks->filter(fn (Track $track, string $key): bool => $progress[$key]->status === $status);
            $progress = array_intersect_key($progress, $tracks->all());
        }
        $teachers = $rights->teachers($tracks);
        $ids = array_unique(array_merge(...array_values($teachers), ...[[]]));

        return new self($tracks, $progress, $teachers, User::query()->whereIn('id', $ids)->pluck('name', 'id')->all());
    }
}
