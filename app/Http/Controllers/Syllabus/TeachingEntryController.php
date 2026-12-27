<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Controller;
use App\Http\Requests\Syllabus\TeachingEntryRequest;
use App\Models\LessonPlan;
use App\Models\SyllabusAlert;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusAudit;
use App\Models\TeachingEntry;
use App\Models\User;
use App\Services\Syllabus\Board;
use App\Services\Syllabus\Coverage;
use App\Services\Syllabus\SyllabusCatalog;
use App\Services\Syllabus\SyllabusFigures;
use App\Services\Syllabus\TeachingCalendar;
use App\Services\Syllabus\TeachingLog;
use App\Services\Syllabus\TeachingRights;
use App\Services\Syllabus\TopicState;
use App\Services\Syllabus\Track;
use App\Services\Syllabus\Tracks;
use App\Tenancy\PlatformDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Writing down what was taught, and the history of it. */
class TeachingEntryController extends Controller
{
    use MiqdarPages;

    public function __construct(
        private readonly Coverage $coverage,
        private readonly Tracks $tracks,
        private readonly TeachingRights $rights,
        private readonly TeachingLog $log,
    ) {}

    /** The daily page: own classes first, then the chosen one with its topics. */
    public function create(Request $request): Response
    {
        $user = $this->user($request);
        $isManager = $this->tracks->isManager($user);
        $plan = LessonPlan::query()->with('item')->where('status', 'planned')->find((int) $this->number($request, 'plan'));
        $key = $plan === null ? $this->text($request, 'track', 40) : $plan->assignment_id.':'.($plan->section_id ?? 0);
        // A link to a class opens it in its own session, whichever that is.
        $session = $request->query->has('session') ? null : SyllabusAssignment::query()->whereKey((int) $key)->value('academic_session_id');
        $filters = $this->filters($request);
        $filters['session'] = $session === null ? $filters['session'] : (string) $session;
        $all = $this->tracks->for($user, ['session' => $filters['session']]);
        $mine = $isManager ? $all : $all->intersectByKeys(array_filter($this->rights->teachers($all), fn (array $ids): bool => in_array($user->id, $ids, true)));
        $open = $mine->filter(fn (Track $track): bool => $track->isOpen());
        $board = Board::make($open, $this->coverage, $this->rights);
        $today = TeachingCalendar::day($this->today());

        // With a single class there is nothing to choose.
        $track = $open->count() === 1 ? $open->first() : $open->get($key);
        $plan = $track?->key() === $key ? $plan : null;
        $planned = app(SyllabusFigures::class)->plans($board, $today, $today)->where('status', 'planned')->with(['item', 'teacher:id,name'])->get();
        $recorded = app(SyllabusFigures::class)->entries($board, $today, $today)->with(['item', 'teacher:id,name', 'section', 'assignment.class', 'assignment.subject'])->latest('id')->get();

        return Inertia::render('miqdar/teach', [
            'tracks' => $board->rows(),
            'choices' => $this->choices($user, $open),
            'filters' => ['session' => $filters['session']],
            'chosen' => $track === null ? null : [
                'key' => $track->key(),
                'kinds' => SyllabusCatalog::kinds($track->assignment->syllabus->program),
                'has_quality' => SyllabusCatalog::PROGRAMS[$track->assignment->syllabus->program]['quality'] ?? false,
                'revision_counts' => (bool) $track->assignment->version?->revision_counts,
                'topics' => array_map(fn (TopicState $topic): array => [
                    ...$topic->toArray(),
                    'objectives' => $topic->node->item->objectives,
                    'parts' => $topic->parts,
                    'prerequisite_id' => $topic->node->item->prerequisite_id,
                ], $board->progress[$track->key()]->topics),
                'teachers' => $isManager ? array_map(fn (int $id): array => ['id' => $id, 'name' => $board->names[$id] ?? ''], $board->teachers[$track->key()]) : [],
                'plan' => $plan === null ? null : LessonPlanController::row($plan, $track),
            ],
            'plannedToday' => $planned->map(fn (LessonPlan $row): array => LessonPlanController::row($row, $open[$row->assignment_id.':'.($row->section_id ?? 0)])),
            'recordedToday' => $recorded->map(fn (TeachingEntry $entry): array => SyllabusFigures::entry($entry)),
            'alerts' => SyllabusAlert::query()->where('user_id', $user->id)->whereNull('read_at')->latest('id')->limit(5)->get(['id', 'type', 'title', 'message', 'action_url', 'created_at']),
            'holiday' => $track === null ? null : $this->coverage->calendar->holiday($track->branchId(), $today),
            'today' => $today->toDateString(),
            'earliest' => $isManager ? null : $this->log->earliest()->toDateString(),
            'base' => $this->base($request),
        ]);
    }

    public function store(TeachingEntryRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $track = $this->tracks->find($user, $request->integer('assignment_id'), $request->filled('section_id') ? $request->integer('section_id') : null);
        abort_unless($this->tracks->mayRecord($user, $track), 403);
        $this->log->record($user, $track, $request->validated());

        return redirect($this->base($request).'/teach?track='.$track->key())->with('success', __('The lesson is recorded.'));
    }

    public function index(Request $request): Response
    {
        $user = $this->mayRead($request);
        $filters = $this->filters($request, 30);
        $kind = in_array($this->text($request, 'kind', 20), SyllabusCatalog::KINDS, true) ? $this->text($request, 'kind', 20) : '';
        $cancelled = $request->boolean('cancelled');
        $all = $this->tracks->for($user, ['session' => $filters['session'], 'ended' => true]);
        $tracks = $this->tracks->narrow($all, [...$filters, 'teacher' => '']);
        $isManager = $this->tracks->isManager($user);
        $isReader = $request->routeIs('operator.*');
        $teachers = $isManager || $isReader ? [] : $this->rights->teachers($tracks);

        $entries = app(SyllabusFigures::class)->on(TeachingEntry::query(), $tracks)
            ->with(['item', 'teacher:id,name', 'section', 'assignment.class', 'assignment.subject', 'assignment.session', 'assignment.syllabus', 'assignment.version'])
            ->where('taught_on', '>=', $filters['from'])->where('taught_on', '<=', $filters['to'].' 23:59:59')
            // The teacher who taught it, not whoever has the class now.
            ->when($filters['teacher'], fn ($query, string $id) => $query->where('teacher_id', $id))
            ->when($kind, fn ($query) => $query->where('kind', $kind))
            ->when(! $cancelled, fn ($query) => $query->valid())
            ->orderByDesc('taught_on')->orderByDesc('id')->paginate(25)->withQueryString();
        $changes = SyllabusAudit::query()->with('user:id,name')->where('record_type', 'entry')->whereIn('record_id', $entries->getCollection()->modelKeys())->orderBy('id')->get()->groupBy('record_id');

        return Inertia::render('miqdar/history', [
            'entries' => $entries->through(function (TeachingEntry $entry) use ($user, $tracks, $isManager, $isReader, $teachers, $changes): array {
                $track = $tracks[$entry->assignment_id.':'.($entry->section_id ?? 0)];
                $mayRecord = $isManager || in_array($user->id, $teachers[$track->key()] ?? [], true);

                return [
                    ...SyllabusFigures::entry($entry, $track),
                    'kinds' => SyllabusCatalog::kinds($track->assignment->syllabus->program),
                    'has_quality' => SyllabusCatalog::PROGRAMS[$track->assignment->syllabus->program]['quality'] ?? false,
                    'first_unit' => $entry->item->first_unit,
                    'last_unit' => $entry->item->first_unit + (int) $entry->item->quantity - 1,
                    'version' => $entry->version_id === $track->assignment->version_id ? null : $entry->item->version->number,
                    'can_change' => ! $isReader && $mayRecord && $this->log->canChange($user, $entry, $track, $isManager),
                    'changes' => ($changes->get($entry->id) ?? collect())->map(fn (SyllabusAudit $audit): array => MiqdarController::audit($audit))->values(),
                ];
            }),
            'filters' => [...$filters, 'kind' => $kind, 'cancelled' => $cancelled ? '1' : ''],
            'choices' => $this->choices($user, $all),
            'kinds' => SyllabusCatalog::KINDS,
            'base' => $this->base($request),
            'today' => $this->today()->toDateString(),
        ]);
    }

    public function update(TeachingEntryRequest $request, TeachingEntry $entry): RedirectResponse
    {
        $user = $this->user($request);
        $this->log->correct($user, $entry, $this->trackOf($user, $entry), $request->validated());

        return back()->with('success', __('The entry is corrected. What stood there before is kept.'));
    }

    public function void(Request $request, TeachingEntry $entry): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->log->void($user, $entry, $this->trackOf($user, $entry), $data['reason']);

        return back()->with('success', __('The entry is cancelled and no longer counts.'));
    }

    /** The person has seen an alert, here and in the notifications. */
    public function readAlert(Request $request, SyllabusAlert $alert): RedirectResponse
    {
        abort_unless($alert->user_id === $this->user($request)->id, 404);
        DB::transaction(function () use ($alert): void {
            $alert->update(['read_at' => now()]);
            PlatformDatabase::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $alert->user_id)->whereNull('read_at')
                ->where('data->tenant_id', $alert->tenant_id)->where('data->title', $alert->title)->where('data->message', $alert->message)->update(['read_at' => now()]);
        });

        return back();
    }

    private function trackOf(User $user, TeachingEntry $entry): Track
    {
        return $this->tracks->find($user, $entry->assignment_id, $entry->section_id);
    }
}
