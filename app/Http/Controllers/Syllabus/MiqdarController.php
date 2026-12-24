<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Controller;
use App\Models\LessonPlan;
use App\Models\SyllabusAudit;
use App\Models\TeachingEntry;
use App\Services\Syllabus\Board;
use App\Services\Syllabus\Coverage;
use App\Services\Syllabus\SyllabusFigures;
use App\Services\Syllabus\TeachingCalendar;
use App\Services\Syllabus\TeachingRights;
use App\Services\Syllabus\TopicState;
use App\Services\Syllabus\Tracks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** How far the syllabus is: the dashboard, by class, by subject, one class in detail, and over time. */
class MiqdarController extends Controller
{
    use MiqdarPages;

    public function __construct(private readonly Coverage $coverage, private readonly SyllabusFigures $figures, private readonly Tracks $tracks) {}

    public function dashboard(Request $request): Response
    {
        $user = $this->mayRead($request);
        $filters = $this->filters($request);
        [$all, $board] = $this->board($user, $filters, $this->coverage);
        $today = TeachingCalendar::day($this->today());
        $rows = collect($board->rows());

        return Inertia::render('miqdar/dashboard', [
            'summary' => $board->summary(),
            'units' => $this->figures->units($board),
            'classes' => $this->figures->classes($board),
            'subjects' => $this->figures->subjects($board),
            'teachers' => $this->figures->teachers($board, TeachingCalendar::day($filters['from']), TeachingCalendar::day($filters['to'])),
            'attention' => $rows->where('status', 'behind')->sortBy('difference')->take(8)->values(),
            'upcoming' => $this->upcoming($board, $today, $today->addDays(7)),
            'recent' => $this->figures->entries($board, TeachingCalendar::day($filters['from']), TeachingCalendar::day($filters['to']))
                ->with(['item', 'teacher:id,name', 'section', 'assignment.class', 'assignment.subject'])->orderByDesc('taught_on')->orderByDesc('id')->limit(8)->get()
                ->map(fn (TeachingEntry $entry): array => SyllabusFigures::entry($entry)),
            'filters' => $filters,
            'choices' => $this->choices($user, $all),
            'base' => $this->base($request),
            'canManage' => $this->tracks->isManager($user),
        ]);
    }

    public function classes(Request $request): Response
    {
        $user = $this->mayRead($request);
        $filters = $this->filters($request);
        [$all, $board] = $this->board($user, $filters, $this->coverage);

        return Inertia::render('miqdar/classes', [
            'classes' => $this->figures->classes($board),
            // One class was chosen: its subjects, each with where it stands.
            'subjects' => $filters['class'] === '' ? null : $board->rows(),
            'summary' => $board->summary(),
            'filters' => $filters,
            'choices' => $this->choices($user, $all),
            'base' => $this->base($request),
        ]);
    }

    public function subjects(Request $request): Response
    {
        $user = $this->mayRead($request);
        $filters = $this->filters($request);
        [$all, $board] = $this->board($user, $filters, $this->coverage);

        return Inertia::render('miqdar/subjects', [
            'subjects' => $this->figures->subjects($board),
            'classes' => $filters['subject'] === '' ? null : $board->rows(),
            'summary' => $board->summary(),
            'filters' => $filters,
            'choices' => $this->choices($user, $all),
            'base' => $this->base($request),
        ]);
    }

    /** One class and subject: every topic, what was taught and what is planned. */
    public function progress(Request $request, int $assignment, ?int $section = null): Response
    {
        $user = $this->mayRead($request);
        $track = $this->tracks->find($user, $assignment, $section);
        $asOf = $this->date($request, 'to')?->min(TeachingCalendar::day($this->today()));
        $tracks = collect([$track->key() => $track]);
        $board = Board::make($tracks, $this->coverage, app(TeachingRights::class), $asOf);
        $states = collect($board->progress[$track->key()]->topics)->keyBy(fn (TopicState $topic): int => $topic->node->item->id);
        $today = TeachingCalendar::day($this->today());

        return Inertia::render('miqdar/progress', [
            'track' => $board->row($track->key()),
            'outline' => collect($this->coverage->outline($track)->nodes)->filter(fn ($node): bool => $node->isActive)->map(fn ($node): array => [
                'id' => $node->item->id, 'number' => $node->number, 'title' => $node->item->title, 'depth' => $node->depth, 'is_topic' => $node->isTopic,
                'objectives' => $node->item->objectives, 'state' => $states->get($node->item->id)?->toArray(),
            ])->values(),
            'entries' => $this->figures->on(TeachingEntry::query(), $tracks)
                ->with(['item', 'teacher:id,name', 'section', 'assignment.class', 'assignment.subject'])->orderByDesc('taught_on')->orderByDesc('id')
                ->paginate(15)->withQueryString()->through(fn (TeachingEntry $entry): array => SyllabusFigures::entry($entry)),
            'plans' => $this->upcoming($board, $today, $today->addDays(30)),
            'changes' => SyllabusAudit::query()->with('user:id,name')->where('record_type', 'assignment')->where('record_id', $track->assignment->id)
                ->orWhere(fn ($query) => $query->where('syllabus_id', $track->assignment->syllabus_id)->where('record_type', 'version'))
                ->latest('id')->limit(10)->get()->map(fn (SyllabusAudit $audit): array => self::audit($audit)),
            'asOf' => ($asOf ?? $today)->toDateString(),
            'base' => $this->base($request),
            'canRecord' => $track->isOpen() && ! $request->routeIs('operator.*') && $this->tracks->mayRecord($user, $track),
            'canManage' => $this->tracks->isManager($user),
        ]);
    }

    /** Planned against actual, over the session and by class, subject and teacher. */
    public function analytics(Request $request): Response
    {
        $user = $this->mayRead($request);
        $filters = $this->filters($request, 28);
        [$all, $board] = $this->board($user, $filters, $this->coverage);
        $to = TeachingCalendar::day($filters['to']);
        $rows = collect($board->rows());

        return Inertia::render('miqdar/analytics', [
            'summary' => $board->summary(),
            'timeline' => $this->coverage->timeline($board->tracks, $this->points($board, $to)),
            'rows' => $rows->sortBy(fn (array $row): float => $row['difference'] ?? 999.0)->values(),
            'classes' => $this->figures->classes($board),
            'subjects' => $this->figures->subjects($board),
            'teachers' => $this->figures->teachers($board, TeachingCalendar::day($filters['from']), $to),
            'filters' => $filters,
            'choices' => $this->choices($user, $all),
            'base' => $this->base($request),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function upcoming(Board $board, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values($this->figures->plans($board, $from, $to)->where('status', 'planned')->with(['item', 'teacher:id,name'])->orderBy('planned_on')->orderBy('id')->limit(30)->get()
            ->map(fn (LessonPlan $plan): array => LessonPlanController::row($plan, $board->tracks[$plan->assignment_id.':'.($plan->section_id ?? 0)]))->all());
    }

    /**
     * Up to twelve evenly spaced days from the first lesson day to the last one shown.
     *
     * @return list<CarbonImmutable>
     */
    private function points(Board $board, CarbonImmutable $to): array
    {
        $starts = $board->tracks->map(fn ($track): ?string => $track->startsOn()?->toDateString())->filter();
        if ($starts->isEmpty()) {
            return [];
        }
        $from = TeachingCalendar::day((string) $starts->min());
        $days = (int) $from->diffInDays($to);
        if ($days < 1) {
            return [];
        }
        $steps = min(11, $days);

        return array_map(fn (int $step): CarbonImmutable => $from->addDays((int) round($days * $step / $steps)), range(0, $steps));
    }

    /** @return array<string, mixed> A change as the lists show it. */
    public static function audit(SyllabusAudit $audit): array
    {
        return [
            'id' => $audit->id, 'type' => $audit->record_type, 'action' => $audit->action, 'title' => $audit->title, 'by' => $audit->user?->name,
            'at' => $audit->created_at?->toIso8601String(), 'reason' => $audit->reason, 'old' => $audit->old_values, 'new' => $audit->new_values,
        ];
    }
}
