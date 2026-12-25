<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Controller;
use App\Http\Requests\Syllabus\LessonPlanRequest;
use App\Models\LessonPlan;
use App\Services\Syllabus\Coverage;
use App\Services\Syllabus\LessonPlanner;
use App\Services\Syllabus\SyllabusFigures;
use App\Services\Syllabus\TeachingCalendar;
use App\Services\Syllabus\TopicState;
use App\Services\Syllabus\Track;
use App\Services\Syllabus\Tracks;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The coming lessons, day by day. */
class LessonPlanController extends Controller
{
    use MiqdarPages;

    public function __construct(private readonly Coverage $coverage, private readonly Tracks $tracks, private readonly LessonPlanner $planner) {}

    public function index(Request $request): Response
    {
        $user = $this->mayRead($request);
        $filters = $this->filters($request);
        [$all, $board] = $this->board($user, $filters, $this->coverage);
        $figures = app(SyllabusFigures::class);
        $today = TeachingCalendar::day($this->today());
        $day = $this->date($request, 'week') ?? $today;
        // Saturday to Friday, as the timetable shows a week.
        $start = $day->subDays(($day->dayOfWeek + 1) % 7);
        $end = $start->addDays(6);
        $with = ['item', 'teacher:id,name'];
        $row = fn (LessonPlan $plan): array => self::row($plan, $board->tracks[$plan->assignment_id.':'.($plan->section_id ?? 0)]);
        $isManager = $this->tracks->isManager($user);
        $canPlan = fn (string $key): bool => ! $request->routeIs('operator.*') && $board->tracks[$key]->isOpen() && ($isManager || in_array($user->id, $board->teachers[$key], true));
        $branchIds = $board->tracks->map(fn (Track $track): ?int => $track->branchId())->unique()->values();

        return Inertia::render('miqdar/planner', [
            'plans' => $figures->plans($board, $start, $end)->with($with)->orderBy('planned_on')->orderBy('id')->get()->map($row)->values(),
            // Days that are over and nobody said what became of the lesson.
            'delayed' => $figures->plans($board, $today->subDays(60), $today->subDay())->where('status', 'planned')->with($with)->orderBy('planned_on')->limit(50)->get()->map($row)->values(),
            'tracks' => $board->tracks->keys()->map(fn (string $key): array => [
                ...$board->row($key),
                'can_plan' => $canPlan($key),
                'teacher_options' => array_map(fn (int $id): array => ['id' => $id, 'name' => $board->names[$id] ?? ''], $board->teachers[$key]),
                'has_timetable' => $this->coverage->calendar->hasTimetable($board->tracks[$key]),
                'days' => array_map(fn (CarbonImmutable $on): string => $on->toDateString(), $this->coverage->calendar->days($board->tracks[$key], $start, $end)),
                'topics' => array_values(array_map(fn (TopicState $topic): array => ['id' => $topic->node->item->id, 'name' => $topic->node->number.' '.$topic->node->item->title, 'percent' => $topic->toArray()['percent']],
                    array_filter($board->progress[$key]->topics, fn (TopicState $topic): bool => ! $topic->isComplete()))),
            ])->values(),
            'days' => array_map(function (int $offset) use ($start, $branchIds): array {
                $on = $start->addDays($offset);
                // A holiday of one branch is named only when all the classes shown are in it.
                $names = $branchIds->map(fn (?int $id): ?string => $this->coverage->calendar->holiday($id, $on))->unique();

                return ['date' => $on->toDateString(), 'holiday' => $names->count() === 1 ? $names->first() : null];
            }, range(0, 6)),
            'reasons' => LessonPlan::REASONS,
            'today' => $today->toDateString(),
            'week' => ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'before' => $start->subDays(7)->toDateString(), 'after' => $start->addDays(7)->toDateString()],
            'filters' => $filters,
            'choices' => $this->choices($user, $all),
            'base' => $this->base($request),
        ]);
    }

    public function store(LessonPlanRequest $request): RedirectResponse
    {
        $track = $this->track($request, $request->integer('assignment_id'), $request->filled('section_id') ? $request->integer('section_id') : null);
        $this->planner->plan($this->user($request), $track, $request->validated());

        return back()->with('success', __('The lesson is planned.'));
    }

    /** Plans the rest of a week for one class, or for all classes shown. */
    public function fill(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'week' => ['required', 'date_format:Y-m-d'],
            'tracks' => ['required', 'array', 'min:1', 'max:100'],
            'tracks.*' => ['string', 'regex:/^\d+:\d+$/'],
        ]);
        $start = TeachingCalendar::day($data['week']);
        $count = 0;
        foreach (array_unique($data['tracks']) as $key) {
            [$assignmentId, $sectionId] = array_map(fn (string $id): int => (int) $id, explode(':', $key));
            $count += $this->planner->fill($this->user($request), $this->track($request, $assignmentId, $sectionId ?: null), $start, $start->addDays(6));
        }
        $this->refuseIf($count === 0, __('Nothing to plan: these days have lessons already, are no teaching days, or are over.'));

        return back()->with('success', __(':count lessons are planned.', ['count' => $count]));
    }

    public function update(Request $request, LessonPlan $plan): RedirectResponse
    {
        $data = $request->validate(['planned_on' => ['required', 'date_format:Y-m-d']]);
        $this->planner->move($this->user($request), $plan, $this->track($request, $plan->assignment_id, $plan->section_id), $data['planned_on']);

        return back()->with('success', __('The lesson is moved.'));
    }

    public function missed(Request $request, LessonPlan $plan): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(LessonPlan::REASONS)],
            'note' => ['nullable', 'required_if:reason,other', 'string', 'max:255'],
            'move_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $this->planner->missed($this->user($request), $plan, $this->track($request, $plan->assignment_id, $plan->section_id), $data['reason'], $data['note'] ?? null, $data['move_to'] ?? null);

        return back()->with('success', __('Noted that the lesson was not held.'));
    }

    public function destroy(Request $request, LessonPlan $plan): RedirectResponse
    {
        $this->planner->remove($this->user($request), $plan, $this->track($request, $plan->assignment_id, $plan->section_id));

        return back()->with('success', __('The lesson is taken out of the plan.'));
    }

    private function track(Request $request, int $assignmentId, ?int $sectionId): Track
    {
        $user = $this->user($request);
        $track = $this->tracks->find($user, $assignmentId, $sectionId);
        abort_unless($this->tracks->mayRecord($user, $track), 403);

        return $track;
    }

    /** @return array<string, mixed> A planned lesson as the lists show it. */
    public static function row(LessonPlan $plan, Track $track): array
    {
        return [
            'id' => $plan->id, 'track' => $track->key(), 'class' => $track->placeName(), 'subject' => $track->assignment->subject->name, 'item_id' => $plan->item_id,
            'topic' => $plan->item->title, 'planned_on' => $plan->planned_on->toDateString(), 'first_planned_on' => $plan->first_planned_on?->toDateString(),
            'teacher' => $plan->teacher?->name, 'periods' => $plan->periods, 'quantity' => $plan->quantity, 'measure' => $plan->item->measure, 'unit_label' => $plan->item->unit_label,
            'note' => $plan->note, 'status' => $plan->status, 'missed_reason' => $plan->missed_reason, 'missed_note' => $plan->missed_note,
        ];
    }
}
