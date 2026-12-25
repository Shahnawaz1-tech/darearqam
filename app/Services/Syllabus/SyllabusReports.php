<?php

namespace App\Services\Syllabus;

use App\Models\TeachingEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The reports of the module. Each is a list of columns and rows made from the
 * same board, so the page, the spreadsheet and the printed sheet agree.
 *
 * @phpstan-type Column array{label: string, type: 'text'|'number'|'percent'|'date'}
 * @phpstan-type Report array{columns: list<Column>, rows: list<list<string|int|float|null>>}
 */
class SyllabusReports
{
    public const REPORTS = [
        'completion', 'classes', 'sections', 'subjects', 'teachers', 'session', 'daily', 'weekly', 'monthly', 'remaining', 'delayed', 'hifz', 'nazra',
    ];

    /** Those that look at a period, not only at the state on the last day. */
    public const PERIOD = ['teachers', 'daily', 'weekly', 'monthly', 'hifz', 'nazra'];

    public function __construct(private readonly SyllabusFigures $figures, private readonly Coverage $coverage) {}

    public static function title(string $report): string
    {
        return match ($report) {
            'classes' => (string) __('Class-wise syllabus coverage'),
            'sections' => (string) __('Section-wise syllabus progress'),
            'subjects' => (string) __('Subject-wise syllabus coverage'),
            'teachers' => (string) __('Teacher-wise teaching progress'),
            'session' => (string) __('Syllabus of the session'),
            'daily' => (string) __('Daily teaching log'),
            'weekly' => (string) __('Weekly teaching report'),
            'monthly' => (string) __('Monthly syllabus progress'),
            'remaining' => (string) __('Remaining syllabus'),
            'delayed' => (string) __('Delayed syllabus'),
            'hifz' => (string) __('Hifz syllabus progress'),
            'nazra' => (string) __('Nazra syllabus progress'),
            default => (string) __('Syllabus completion'),
        };
    }

    /** @return Report */
    public function make(string $report, Board $board, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($report) {
            'classes' => $this->classes($board),
            'sections' => $this->sections($board),
            'subjects' => $this->subjects($board),
            'teachers' => $this->teachers($board, $from, $to),
            'session' => $this->session($board),
            'daily' => $this->daily($board, $from, $to),
            'weekly' => $this->weekly($board, $from, $to),
            'monthly' => $this->monthly($board, $from, $to),
            'remaining' => $this->topics($board, fn (TopicState $topic): bool => ! $topic->isComplete()),
            'delayed' => $this->topics($board, fn (TopicState $topic): bool => $topic->isLate(), late: $to),
            'hifz', 'nazra' => $this->quran($board, $report, $from, $to),
            default => $this->completion($board),
        };
    }

    public static function statusName(string $status): string
    {
        return match ($status) {
            'completed' => (string) __('Completed'),
            'ahead' => (string) __('Ahead of plan'),
            'on_track' => (string) __('On track'),
            'behind' => (string) __('Behind plan'),
            'not_started' => (string) __('Not started yet'),
            'no_dates' => (string) __('No dates set'),
            default => (string) __('Not published yet'),
        };
    }

    /** @return Report */
    private function completion(Board $board): array
    {
        return [
            'columns' => $this->columns([[__('Class')], [__('Subject')], [__('Teacher')], [__('Completed %'), 'percent'], [__('Planned %'), 'percent'], [__('Difference'), 'number'],
                [__('Topics left'), 'number'], [__('Status')], [__('Target date'), 'date'], [__('Expected finish (estimate)'), 'date']]),
            'rows' => $this->rows($board, function (Track $track, Progress $progress, string $key) use ($board): array {
                return [$track->placeName(), $track->assignment->subject->name, implode(', ', $board->teacherNames($key)), $progress->done(), $progress->planned(), $progress->difference(),
                    count($progress->topics) - $progress->completedTopics(), self::statusName($progress->status), $progress->targetOn?->toDateString(), $progress->estimatedOn?->toDateString()];
            }),
        ];
    }

    /** @return Report */
    private function classes(Board $board): array
    {
        return [
            'columns' => $this->columns([[__('Class')], [__('Section')], [__('Department')], [__('Subjects'), 'number'], [__('Completed subjects'), 'number'], [__('Completed %'), 'percent'],
                [__('Planned %'), 'percent'], [__('Topics done'), 'number'], [__('Topics left'), 'number'], [__('Behind plan'), 'number'], [__('Status')]]),
            'rows' => array_map(fn (array $row): array => [$row['class'], $row['section'], $row['department'], $row['subjects'], $row['statuses']['completed'], $row['percent'], $row['planned_percent'],
                $row['topics']['completed'], $row['topics']['remaining'], $row['statuses']['behind'], self::statusName($row['status'])], $this->figures->classes($board)),
        ];
    }

    /** @return Report */
    private function sections(Board $board): array
    {
        return [
            'columns' => $this->columns([[__('Class')], [__('Section')], [__('Subject')], [__('Teacher')], [__('Completed %'), 'percent'], [__('Planned %'), 'percent'], [__('Topics done'), 'number'],
                [__('Topics left'), 'number'], [__('Current topic')], [__('Next topic')], [__('Status')]]),
            'rows' => $this->rows($board, fn (Track $track, Progress $progress, string $key): ?array => $track->section === null ? null : [
                $track->className(), $track->section->name, $track->assignment->subject->name, implode(', ', $board->teacherNames($key)), $progress->done(), $progress->planned(),
                $progress->completedTopics(), count($progress->topics) - $progress->completedTopics(), $progress->current?->node->item->title, $progress->next?->node->item->title, self::statusName($progress->status),
            ]),
        ];
    }

    /** @return Report */
    private function subjects(Board $board): array
    {
        return [
            'columns' => $this->columns([[__('Subject')], [__('Classes'), 'number'], [__('Completed %'), 'percent'], [__('Planned %'), 'percent'], [__('Difference'), 'number'],
                [__('Topics done'), 'number'], [__('Topics left'), 'number'], [__('Classes behind'), 'number'], [__('Status')]]),
            'rows' => array_map(fn (array $row): array => [$row['subject'], $row['classes'], $row['percent'], $row['planned_percent'], $row['difference'],
                $row['topics']['completed'], $row['topics']['remaining'], $row['statuses']['behind'], self::statusName($row['status'])], $this->figures->subjects($board)),
        ];
    }

    /** @return Report */
    private function teachers(Board $board, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'columns' => $this->columns([[__('Teacher')], [__('Classes and subjects'), 'number'], [__('Completed %'), 'percent'], [__('Planned %'), 'percent'], [__('Behind plan'), 'number'],
                [__('Lessons recorded'), 'number'], [__('Days'), 'number'], [__('Periods'), 'number'], [__('Minutes'), 'number']]),
            'rows' => array_map(fn (array $row): array => [$row['teacher'], $row['classes'], $row['percent'], $row['planned_percent'], $row['statuses']['behind'],
                $row['lessons'], $row['days'], $row['periods'], $row['minutes']], $this->figures->teachers($board, $from, $to)),
        ];
    }

    /** @return Report The outlines themselves, each syllabus once. */
    private function session(Board $board): array
    {
        $rows = [];
        foreach ($board->tracks->unique(fn (Track $track): int => $track->assignment->syllabus_id) as $track) {
            foreach ($this->coverage->outline($track)->nodes as $node) {
                if ($node->isActive) {
                    $rows[] = [$track->assignment->syllabus->title, $node->number, str_repeat('— ', $node->depth).$node->item->title,
                        $node->isTopic ? $this->quantity($node->item->quantity) : null, $node->isTopic ? SyllabusCatalog::unit($node->item->measure, $node->item->unit_label) : null,
                        $node->item->periods, $node->from?->toDateString(), $node->to?->toDateString()];
                }
            }
        }

        return [
            'columns' => $this->columns([[__('Syllabus')], [__('No.')], [__('Topic')], [__('Quantity'), 'number'], [__('Unit')], [__('Periods'), 'number'], [__('Planned from'), 'date'], [__('Planned to'), 'date']]),
            'rows' => $rows,
        ];
    }

    /** @return Report */
    private function daily(Board $board, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->figures->entries($board, $from, $to)->with(['item', 'teacher:id,name'])->orderByDesc('taught_on')->orderByDesc('id')->get()
            ->map(function (TeachingEntry $entry) use ($board): array {
                $track = $board->tracks[$entry->assignment_id.':'.($entry->section_id ?? 0)];

                return [$entry->taught_on->toDateString(), $track->placeName(), $track->assignment->subject->name, $entry->item->title, self::taught($entry), SyllabusCatalog::kindName($entry->kind),
                    $entry->teacher?->name, $entry->periods, $entry->minutes, $entry->remarks];
            });

        return [
            'columns' => $this->columns([[__('Date'), 'date'], [__('Class')], [__('Subject')], [__('Topic')], [__('Taught')], [__('Kind')], [__('Teacher')], [__('Periods'), 'number'], [__('Minutes'), 'number'], [__('Remarks')]]),
            'rows' => array_values($rows->all()),
        ];
    }

    /** @return Report */
    private function weekly(Board $board, CarbonImmutable $from, CarbonImmutable $to): array
    {
        // The week of a madrasa runs from Saturday to Friday.
        $weekOf = fn (TeachingEntry $entry): string => $entry->taught_on->subDays(($entry->taught_on->dayOfWeek + 1) % 7)->toDateString();
        $rows = $this->figures->entries($board, $from, $to)->with('item')->orderBy('taught_on')->get()
            ->groupBy(fn (TeachingEntry $entry): string => $weekOf($entry).'|'.$entry->assignment_id.':'.($entry->section_id ?? 0))
            ->sortKeysDesc()
            ->map(function (Collection $entries, string $group) use ($board): array {
                [$week, $key] = explode('|', $group);
                $track = $board->tracks[$key];
                $new = $entries->filter(fn (TeachingEntry $entry): bool => $entry->counts);

                return [$week, $track->placeName(), $track->assignment->subject->name, $entries->count(), $entries->map(fn (TeachingEntry $entry): string => $entry->taught_on->toDateString())->unique()->count(),
                    (int) $entries->sum('periods'), $new->map(fn (TeachingEntry $entry): string => $entry->item->title.' '.self::taught($entry))->implode('; '), $entries->count() - $new->count()];
            });

        return [
            'columns' => $this->columns([[__('Week from'), 'date'], [__('Class')], [__('Subject')], [__('Lessons'), 'number'], [__('Days'), 'number'], [__('Periods'), 'number'], [__('Newly taught')], [__('Revision lessons'), 'number']]),
            'rows' => array_values($rows->all()),
        ];
    }

    /** @return Report How far each class was when the month began and ended. */
    private function monthly(Board $board, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        // At most a year: each month needs the state of its last day.
        for ($month = $to->startOfMonth(), $i = 0; $i < 12 && $month->endOfMonth()->greaterThanOrEqualTo($from); $month = $month->subMonthNoOverflow(), $i++) {
            $last = $month->endOfMonth()->startOfDay()->min($to);
            $before = $this->coverage->of($board->tracks, $month->subDay());
            $after = $this->coverage->of($board->tracks, $last);
            foreach ($board->tracks as $key => $track) {
                if ($after[$key]->status !== 'not_ready') {
                    $rows[] = [$month->format('Y-m'), $track->placeName(), $track->assignment->subject->name, $before[$key]->done(), $after[$key]->done(),
                        round($after[$key]->done() - $before[$key]->done(), 1), $after[$key]->planned(), self::statusName($after[$key]->status)];
                }
            }
        }

        return [
            'columns' => $this->columns([[__('Month')], [__('Class')], [__('Subject')], [__('At the start %'), 'percent'], [__('At the end %'), 'percent'], [__('Progress in the month'), 'number'], [__('Planned %'), 'percent'], [__('Status')]]),
            'rows' => $rows,
        ];
    }

    /**
     * @param  \Closure(TopicState): bool  $wanted
     * @return Report
     */
    private function topics(Board $board, \Closure $wanted, ?CarbonImmutable $late = null): array
    {
        $rows = [];
        foreach ($board->tracks as $key => $track) {
            foreach ($board->progress[$key]->topics as $topic) {
                if ($wanted($topic)) {
                    $item = $topic->node->item;
                    $to = $topic->node->to;
                    $rows[] = [$track->placeName(), $track->assignment->subject->name, implode(', ', $board->teacherNames($key)), $topic->node->number.' '.$item->title,
                        $this->quantity($topic->quantity), $this->quantity($topic->done), $this->quantity($topic->remaining()), SyllabusCatalog::unit($item->measure, $item->unit_label), $to?->toDateString(),
                        ...($late === null ? [] : [$to === null ? null : (int) $to->diffInDays($late)])];
                }
            }
        }

        return [
            'columns' => $this->columns([[__('Class')], [__('Subject')], [__('Teacher')], [__('Topic')], [__('Planned'), 'number'], [__('Completed'), 'number'], [__('Remaining'), 'number'], [__('Unit')], [__('Planned to'), 'date'],
                ...($late === null ? [] : [[__('Days late'), 'number']])]),
            'rows' => $rows,
        ];
    }

    /**
     * What a Hifz or Nazra class was taught. The memorisation of each student
     * is in the Hifz records, not here.
     *
     * @return Report
     */
    private function quran(Board $board, string $program, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $kinds = SyllabusCatalog::kinds($program);
        $counts = $this->figures->entries($board, $from, $to)->toBase()->groupBy('assignment_id', 'section_id', 'kind')->selectRaw('assignment_id, section_id, kind, COUNT(*) as lessons')->get()
            ->mapWithKeys(fn (object $row): array => [$row->assignment_id.':'.(int) $row->section_id.':'.$row->kind => (int) $row->lessons]);
        $quality = $this->figures->entries($board, $from, $to)->toBase()->whereIn('quality', ['needs_work', 'weak'])->groupBy('assignment_id', 'section_id')->selectRaw('assignment_id, section_id, COUNT(*) as lessons')->get()
            ->mapWithKeys(fn (object $row): array => [$row->assignment_id.':'.(int) $row->section_id => (int) $row->lessons]);

        return [
            'columns' => $this->columns([[__('Class')], [__('Teacher')], [__('Completed')], [__('Remaining')], [__('Completed %'), 'percent'], [__('Current topic')], [__('Next topic')],
                ...array_map(fn (string $kind): array => [SyllabusCatalog::kindName($kind), 'number'], $kinds), [__('Lessons that need work'), 'number'], [__('Status')]]),
            'rows' => $this->rows($board, function (Track $track, Progress $progress, string $key) use ($board, $program, $kinds, $counts, $quality): ?array {
                $amount = fn (bool $done): string => implode(', ', array_map(fn (array $total): string => $this->quantity($done ? $total['done'] : $total['remaining']).' '.SyllabusCatalog::unit($total['measure'], $total['unit_label']), $progress->totals));

                return $track->assignment->syllabus->program !== $program ? null : [
                    $track->title(), implode(', ', $board->teacherNames($key)), $amount(true), $amount(false), $progress->done(), $progress->current?->node->item->title, $progress->next?->node->item->title,
                    ...array_map(fn (string $kind): int => $counts->get("{$key}:{$kind}", 0), $kinds), $quality->get($key, 0), self::statusName($progress->status),
                ];
            }),
        ];
    }

    /** "21–25 Pages", or "50%" of a single lesson. */
    public static function taught(TeachingEntry $entry): string
    {
        $item = $entry->item;
        if ($item->quantity <= 1) {
            return ((int) round($entry->to_quantity / max(0.01, $item->quantity) * 100)).'%';
        }

        return ($item->first_unit + (int) $entry->from_quantity).'–'.($item->first_unit + (int) $entry->to_quantity - 1).' '.SyllabusCatalog::unit($item->measure, $item->unit_label);
    }

    private function quantity(float $value): int|float
    {
        return floor($value) === $value ? (int) $value : round($value, 2);
    }

    /**
     * @param  \Closure(Track, Progress, string): (list<string|int|float|null>|null)  $row
     * @return list<list<string|int|float|null>>
     */
    private function rows(Board $board, \Closure $row): array
    {
        return array_values(array_filter($board->tracks->map(fn (Track $track, string $key): ?array => $row($track, $board->progress[$key], $key))->all(), fn (?array $cells): bool => $cells !== null));
    }

    /**
     * @param  list<array{0: mixed, 1?: 'text'|'number'|'percent'|'date'}>  $columns
     * @return list<Column>
     */
    private function columns(array $columns): array
    {
        return array_map(fn (array $column): array => ['label' => (string) $column[0], 'type' => $column[1] ?? 'text'], $columns);
    }
}
