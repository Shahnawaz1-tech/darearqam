<?php

namespace App\Services\Syllabus;

use App\Models\LessonPlan;
use App\Models\TeachingEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use stdClass;

/** The groups and lists the dashboard, the class and subject views and the analytics show. */
class SyllabusFigures
{
    /**
     * One row for each class, or each section with its own progress.
     *
     * @return list<array<string, mixed>>
     */
    public function classes(Board $board): array
    {
        $groups = $board->groups(fn (Track $track): array => [$track->assignment->class_id.':'.($track->section->id ?? 0)]);

        return array_values(array_map(function (array $group) use ($board): array {
            $track = $board->tracks[$group['keys'][0]];

            return [
                'key' => $track->assignment->class_id.':'.($track->section->id ?? 0),
                'class_id' => $track->assignment->class_id, 'section_id' => $track->section?->id,
                'class' => $track->className(), 'section' => $track->section?->name, 'department' => $track->assignment->class->department?->localName(),
                'subjects' => count($group['keys']), ...$this->plain($group),
            ];
        }, $groups));
    }

    /**
     * One row for each subject. Classes keep their own subject records, so
     * those with the same name belong together.
     *
     * @return list<array<string, mixed>>
     */
    public function subjects(Board $board): array
    {
        $groups = $board->groups(fn (Track $track): array => [self::subjectKey($track)]);
        ksort($groups);

        return array_values(array_map(function (array $group) use ($board): array {
            $subject = $board->tracks[$group['keys'][0]]->assignment->subject;

            return ['key' => $subject->id, 'subject_id' => $subject->id, 'subject' => $subject->name, 'classes' => count($group['keys']), ...$this->plain($group)];
        }, $groups));
    }

    public static function subjectKey(Track $track): string
    {
        return mb_strtolower(trim($track->assignment->subject->name));
    }

    /**
     * One row for each teacher, with the lessons they recorded in the period.
     *
     * @return list<array<string, mixed>>
     */
    public function teachers(Board $board, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $lessons = $this->entries($board, $from, $to)->toBase()->whereNotNull('teacher_id')->groupBy('teacher_id')
            ->selectRaw('teacher_id, COUNT(*) as lessons, COUNT(DISTINCT taught_on) as days, SUM(COALESCE(periods, 0)) as periods, SUM(COALESCE(minutes, 0)) as minutes')
            ->get()->keyBy(fn (stdClass $row): int => (int) $row->teacher_id);
        $groups = $board->groups(fn (Track $track, string $key): array => $board->teachers[$key]);

        $rows = [];
        foreach ($groups as $key => $group) {
            $id = (int) $key;
            $taught = $lessons->get($id);
            $rows[] = [
                'key' => $id, 'teacher_id' => $id, 'teacher' => $board->names[$id] ?? '', 'classes' => count($group['keys']),
                'lessons' => (int) ($taught->lessons ?? 0), 'days' => (int) ($taught->days ?? 0),
                'periods' => (int) ($taught->periods ?? 0), 'minutes' => (int) ($taught->minutes ?? 0),
                ...$this->plain($group),
            ];
        }
        usort($rows, fn (array $a, array $b): int => $a['teacher'] <=> $b['teacher']);

        return $rows;
    }

    /**
     * The planned amounts of the board, one line for each unit. Units are never
     * added to each other.
     *
     * @return list<array{measure: string, unit_label: string|null, planned: float, done: float, remaining: float}>
     */
    public function units(Board $board): array
    {
        $units = [];
        foreach ($board->progress as $progress) {
            foreach ($progress->totals as $total) {
                $key = $total['measure'].'|'.$total['unit_label'];
                $units[$key] = [
                    'measure' => $total['measure'], 'unit_label' => $total['unit_label'],
                    'planned' => ($units[$key]['planned'] ?? 0.0) + $total['planned'],
                    'done' => ($units[$key]['done'] ?? 0.0) + $total['done'],
                    'remaining' => ($units[$key]['remaining'] ?? 0.0) + $total['remaining'],
                ];
            }
        }

        return array_values($units);
    }

    /** @return Builder<TeachingEntry> The valid entries of the board in a period. */
    public function entries(Board $board, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->on(TeachingEntry::query()->valid(), $board->tracks)
            ->where('taught_on', '>=', $from->startOfDay())->where('taught_on', '<=', $to->endOfDay());
    }

    /** @return Builder<LessonPlan> */
    public function plans(Board $board, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->on(LessonPlan::query(), $board->tracks)
            ->where('planned_on', '>=', $from->startOfDay())->where('planned_on', '<=', $to->endOfDay());
    }

    /**
     * Limits entries or plans to some tracks. A section of a class sees only
     * its own, even though both follow the same assignment.
     *
     * @template TModel of TeachingEntry|LessonPlan
     *
     * @param  Builder<TModel>  $query
     * @param  Collection<string, Track>  $tracks
     * @return Builder<TModel>
     */
    public function on(Builder $query, Collection $tracks): Builder
    {
        $whole = $tracks->filter(fn (Track $track): bool => $track->section === null)->map(fn (Track $track): int => $track->assignment->id)->unique()->values();
        $sections = $tracks->filter(fn (Track $track): bool => $track->section !== null)->groupBy(fn (Track $track): int => $track->assignment->id);

        return $query->where(function (Builder $where) use ($whole, $sections): void {
            $where->where(fn (Builder $class) => $class->whereIn('assignment_id', $whole)->whereNull('section_id'));
            foreach ($sections as $assignmentId => $own) {
                $where->orWhere(fn (Builder $section) => $section->where('assignment_id', $assignmentId)->whereIn('section_id', $own->map(fn (Track $track): ?int => $track->section?->id)->values()));
            }
        });
    }

    /** @return array<string, mixed> An entry as the lists show it. */
    public static function entry(TeachingEntry $entry, ?Track $track = null): array
    {
        $item = $entry->item;

        return [
            'id' => $entry->id,
            'taught_on' => $entry->taught_on->toDateString(),
            'class' => $track?->placeName() ?? $entry->assignment->class->name.($entry->section === null ? '' : " ({$entry->section->name})"),
            'subject' => $entry->assignment->subject->name,
            'topic' => $item->title,
            'measure' => $item->measure,
            'unit_label' => $item->unit_label,
            // As the teacher entered it: page 21 to 25, or the part of a lesson.
            'from' => $item->quantity > 1 ? $item->first_unit + (int) $entry->from_quantity : null,
            'to' => $item->quantity > 1 ? $item->first_unit + (int) $entry->to_quantity - 1 : null,
            'part' => $item->quantity > 1 ? null : (int) round($entry->to_quantity / max(0.01, $item->quantity) * 100),
            'quantity' => $entry->quantity,
            'kind' => $entry->kind,
            'counts' => $entry->counts,
            'teacher' => $entry->teacher?->name,
            'periods' => $entry->periods,
            'minutes' => $entry->minutes,
            'reference' => $entry->reference,
            'quality' => $entry->quality,
            'remarks' => $entry->remarks,
            'is_cancelled' => $entry->voided_at !== null,
            'void_reason' => $entry->void_reason,
        ];
    }

    /**
     * @param  array{keys: list<string>, percent: float|null, planned: float|null, difference: float|null, status: string, statuses: array<string, int>, topics: array{total: int, completed: int, remaining: int, late: int}}  $group
     * @return array<string, mixed>
     */
    private function plain(array $group): array
    {
        return ['percent' => $group['percent'], 'planned_percent' => $group['planned'], 'difference' => $group['difference'], 'status' => $group['status'], 'statuses' => $group['statuses'], 'topics' => $group['topics']];
    }
}
