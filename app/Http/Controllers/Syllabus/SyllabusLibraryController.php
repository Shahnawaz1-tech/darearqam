<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Controller;
use App\Http\Requests\Syllabus\SyllabusRequest;
use App\Models\AcademicSession;
use App\Models\Syllabus;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusAudit;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Models\TeachingEntry;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Services\Syllabus\Board;
use App\Services\Syllabus\Coverage;
use App\Services\Syllabus\Outline;
use App\Services\Syllabus\OutlineNode;
use App\Services\Syllabus\SyllabusBuilder;
use App\Services\Syllabus\SyllabusCatalog;
use App\Services\Syllabus\TeachingRights;
use App\Services\Syllabus\Tracks;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The syllabi of the madrasa, and the builder of one. */
class SyllabusLibraryController extends Controller
{
    use MiqdarPages;

    public function __construct(
        private readonly SyllabusBuilder $builder,
        private readonly SyllabusCatalog $catalog,
        private readonly AcademicOptions $options,
        private readonly StudentAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Syllabus::class);
        $user = $this->user($request);
        $show = $this->text($request, 'show', 20);
        $show = in_array($show, ['templates', 'archived'], true) ? $show : 'syllabi';
        $filters = [
            'session' => $request->query->has('session') ? $this->number($request, 'session') : (string) $this->options->defaultSession()?->id,
            'department' => $this->number($request, 'department'), 'program' => $this->text($request, 'program', 20), 'search' => $this->text($request, 'search'),
        ];

        $syllabi = $this->visible($user)
            ->where('is_template', $show === 'templates')
            ->when($show !== 'templates', fn (Builder $query) => $query->where('status', $show === 'archived' ? '=' : '!=', 'archived'))
            ->when($show === 'syllabi' && $filters['session'] !== '', fn (Builder $query) => $query->where('academic_session_id', $filters['session']))
            ->when($filters['department'] !== '', fn (Builder $query) => $query->where('department_id', $filters['department']))
            ->when(array_key_exists($filters['program'], SyllabusCatalog::PROGRAMS), fn (Builder $query) => $query->where('program', $filters['program']))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where('title', 'like', $this->like($filters['search'])))
            ->with(['session:id,name', 'department', 'branch:id,name', 'ownProgram', 'versions' => fn ($versions) => $versions->withCount(['items as topics' => fn (Builder $items) => $items->where('is_active', true)->whereNotExists(
                fn ($children) => $children->selectRaw('1')->from('syllabus_items as below')->whereColumn('below.parent_id', 'syllabus_items.id'))]),
                'assignments' => fn ($assignments) => $assignments->where('status', 'active')->with(['class:id,name,tenant_id', 'subject:id,name,tenant_id', 'section:id,name,tenant_id'])])
            ->latest('updated_at')->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('miqdar/library', [
            'syllabi' => $syllabi->through(fn (Syllabus $syllabus): array => [
                ...$this->summary($syllabus),
                'topics' => (int) $syllabus->versions->first()?->getAttribute('topics'),
                'has_draft' => $syllabus->versions->contains(fn (SyllabusVersion $version): bool => $version->isDraft()),
                'classes' => $syllabus->assignments->map(fn (SyllabusAssignment $assignment): string => $assignment->class->name.($assignment->section === null ? '' : " ({$assignment->section->name})").' · '.$assignment->subject->name)->values(),
                'can_change' => Gate::allows('update', $syllabus),
            ]),
            'show' => $show,
            'filters' => $filters,
            'sessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'programs' => array_keys(SyllabusCatalog::PROGRAMS),
            'base' => $this->base($request),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Syllabus::class);

        return $this->form($request, null);
    }

    public function store(SyllabusRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $source = null;
        if ($request->input('start_with') === 'copy') {
            $source = $this->visible($user)->findOrFail($request->integer('copy_from'));
        }
        $syllabus = $this->builder->create($request->details(), $source, $request->input('start_with') === 'starter', $user);

        return to_route('admin.miqdar.syllabi.show', $syllabus)->with('success', __('The syllabus is ready to be filled in.'));
    }

    /** The builder: the outline, the classes that follow it, and its history. */
    public function show(Request $request, Syllabus $syllabus, Coverage $coverage): Response
    {
        Gate::authorize('view', $syllabus);
        $user = $this->user($request);
        $versions = $syllabus->versions()->with('publisher:id,name')->get();
        $wanted = $this->number($request, 'version');
        /** @var SyllabusVersion $version */
        $version = ($wanted === '' ? null : $versions->firstWhere('number', (int) $wanted)) ?? $versions->firstOrFail();
        $published = $versions->firstWhere('status', 'published');
        $outline = new Outline($version->items()->get());
        $taught = TeachingEntry::query()->whereIn('lineage', array_map(fn (OutlineNode $node): string => $node->item->lineage, $outline->nodes))->distinct()->pluck('lineage')->flip();

        $tracks = app(Tracks::class)->for($user, ['syllabus' => $syllabus->id, 'ended' => true]);
        $board = Board::make($tracks, $coverage, app(TeachingRights::class));

        return Inertia::render('miqdar/builder', [
            'syllabus' => [...$this->summary($syllabus), 'description' => $syllabus->description, 'archived_at' => $syllabus->archived_at?->toDateString()],
            'versions' => $versions->map(fn (SyllabusVersion $row): array => $this->version($row)),
            'version' => $this->version($version),
            'outline' => array_map(fn (OutlineNode $node): array => $this->node($node, $taught->has($node->item->lineage)), $outline->nodes),
            'difference' => $version->isDraft() && $published !== null ? $this->builder->difference($version, $published) : null,
            'assignments' => $syllabus->assignments()->whereIn('class_id', app(ClassAccess::class)->query($user)->select('classes.id'))->with(['class', 'section', 'subject'])->withCount('entries')->orderBy('status')->orderBy('id')->get()
                ->map(fn (SyllabusAssignment $assignment): array => [
                    'id' => $assignment->id, 'class' => $assignment->class->name, 'section' => $assignment->section?->name, 'subject' => $assignment->subject->name, 'by_section' => $assignment->by_section,
                    'status' => $assignment->status, 'ended_on' => $assignment->ended_on?->toDateString(), 'starts_on' => $assignment->starts_on?->toDateString(), 'target_on' => $assignment->target_on?->toDateString(),
                    'has_entries' => (int) $assignment->getAttribute('entries_count') > 0,
                    'tracks' => $tracks->filter(fn ($track): bool => $track->assignment->id === $assignment->id)->keys()->map(fn (string $key): array => $board->row($key))->values(),
                ]),
            'classes' => $this->classChoices($syllabus, $user),
            'changes' => SyllabusAudit::query()->with('user:id,name')->where('syllabus_id', $syllabus->id)->whereIn('record_type', ['syllabus', 'version', 'topic', 'assignment'])
                ->latest('id')->limit(30)->get()->map(fn (SyllabusAudit $audit): array => MiqdarController::audit($audit)),
            'measures' => SyllabusCatalog::MEASURES,
            'maxDepth' => Outline::MAX_DEPTH,
            'canChange' => Gate::allows('update', $syllabus),
            'base' => $this->base($request),
        ]);
    }

    public function edit(Request $request, Syllabus $syllabus): Response
    {
        Gate::authorize('update', $syllabus);

        return $this->form($request, $syllabus);
    }

    public function update(SyllabusRequest $request, Syllabus $syllabus): RedirectResponse
    {
        $this->builder->update($syllabus, $request->details(), $this->user($request));

        return to_route('admin.miqdar.syllabi.show', $syllabus)->with('success', __('Syllabus saved.'));
    }

    public function publish(Request $request, SyllabusVersion $version): RedirectResponse
    {
        Gate::authorize('update', $version->syllabus);
        $this->builder->publish($version, $this->user($request));

        return to_route('admin.miqdar.syllabi.show', $version->syllabus_id)->with('success', __('Version :number is published.', ['number' => $version->number]));
    }

    public function revise(Request $request, Syllabus $syllabus): RedirectResponse
    {
        Gate::authorize('update', $syllabus);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->builder->revise($syllabus, $data['note'] ?? null, $this->user($request));

        return to_route('admin.miqdar.syllabi.show', $syllabus)->with('success', __('A new draft is ready. The classes keep the published version until you publish this one.'));
    }

    public function discard(Request $request, SyllabusVersion $version): RedirectResponse
    {
        Gate::authorize('update', $version->syllabus);
        $this->builder->discard($version, $this->user($request));

        return to_route('admin.miqdar.syllabi.show', $version->syllabus_id)->with('success', __('The draft is discarded.'));
    }

    public function spread(Request $request, SyllabusVersion $version): RedirectResponse
    {
        Gate::authorize('update', $version->syllabus);
        $this->builder->spreadDates($version, $this->user($request));

        return back()->with('success', __('The topics are spread over the teaching days.'));
    }

    public function archive(Request $request, Syllabus $syllabus): RedirectResponse
    {
        Gate::authorize('update', $syllabus);
        $this->builder->archive($syllabus, $this->user($request));

        return back()->with('success', __('The syllabus is archived.'));
    }

    public function restore(Request $request, Syllabus $syllabus): RedirectResponse
    {
        Gate::authorize('update', $syllabus);
        $this->builder->restore($syllabus, $this->user($request));

        return back()->with('success', __('The syllabus is in use again.'));
    }

    public function destroy(Request $request, Syllabus $syllabus): RedirectResponse
    {
        Gate::authorize('delete', $syllabus);
        $this->builder->delete($syllabus, $this->user($request));

        return to_route('admin.miqdar.syllabi.index')->with('success', __('The syllabus is deleted.'));
    }

    /** @return Builder<Syllabus> A branch admin sees the branch's syllabi and the shared ones. */
    private function visible(User $user): Builder
    {
        $branchId = $this->access->branchLimit($user);

        return Syllabus::query()->when($branchId !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own->whereNull('branch_id')->orWhere('branch_id', $branchId)));
    }

    private function form(Request $request, ?Syllabus $syllabus): Response
    {
        $user = $this->user($request);
        $version = $syllabus === null ? null : $this->builder->newest($syllabus);
        $from = $syllabus === null ? $this->visible($user)->find((int) $this->number($request, 'from')) : null;
        $source = $syllabus ?? $from;

        return Inertia::render('miqdar/syllabus-form', [
            'syllabus' => $syllabus === null ? null : $this->summary($syllabus),
            'values' => [
                'title' => $source->title ?? '', 'description' => $source->description ?? '',
                'program' => $source === null ? 'general' : ($source->program_id === null ? $source->program : "own:{$source->program_id}"),
                'academic_session_id' => (string) ($syllabus === null ? $this->options->defaultSession()?->id : $syllabus->academic_session_id),
                'department_id' => (string) ($source->department_id ?? ''), 'branch_id' => (string) ($syllabus->branch_id ?? ''),
                'starts_on' => $version?->starts_on?->toDateString() ?? '', 'target_on' => $version?->target_on?->toDateString() ?? '',
                'revision_counts' => $version !== null && $version->revision_counts, 'is_template' => $syllabus === null ? $request->boolean('template') : $syllabus->is_template,
                'copy_from' => (string) ($from->id ?? ''),
            ],
            'isPublished' => $version !== null && ! $version->isDraft(),
            'isAssigned' => $syllabus !== null && $syllabus->assignments()->exists(),
            'programs' => $this->catalog->programs(),
            'starters' => array_values(array_filter(array_keys(SyllabusCatalog::PROGRAMS), fn (string $program): bool => SyllabusCatalog::starter($program) !== [])),
            'sources' => $this->visible($user)->with('session:id,name')->where('status', '!=', 'archived')->orderByDesc('is_template')->orderBy('title')->get()
                ->map(fn (Syllabus $row): array => ['id' => $row->id, 'name' => $row->title, 'session' => $row->session?->name, 'is_template' => $row->is_template]),
            'sessions' => AcademicSession::query()->whereNull('archived_at')->whereNull('closed_at')->orderByDesc('is_current')->orderByDesc('starts_at')->get()
                ->map(fn (AcademicSession $session): array => ['id' => $session->id, 'name' => $session->name, 'starts_at' => $session->starts_at?->toDateString(), 'ends_at' => $session->ends_at?->toDateString()]),
            'departments' => $this->options->departments(),
            'branches' => $this->options->branches($user),
            'base' => $this->base($request),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(Syllabus $syllabus): array
    {
        return [
            'id' => $syllabus->id, 'title' => $syllabus->title, 'program' => $syllabus->program, 'program_name' => $syllabus->ownProgram?->name, 'status' => $syllabus->status,
            'is_template' => $syllabus->is_template, 'session' => $syllabus->session?->name, 'department' => $syllabus->department?->localName(), 'branch' => $syllabus->branch?->name,
            'version' => $syllabus->versions->firstWhere('status', 'published')->number ?? $syllabus->versions->first()?->number,
            'starts_on' => $syllabus->versions->first()?->starts_on?->toDateString(), 'target_on' => $syllabus->versions->first()?->target_on?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function version(SyllabusVersion $version): array
    {
        return [
            'id' => $version->id, 'number' => $version->number, 'status' => $version->status, 'starts_on' => $version->starts_on?->toDateString(), 'target_on' => $version->target_on?->toDateString(),
            'revision_counts' => $version->revision_counts, 'change_note' => $version->change_note, 'published_at' => $version->published_at?->toIso8601String(), 'published_by' => $version->publisher?->name,
        ];
    }

    /** @return array<string, mixed> */
    private function node(OutlineNode $node, bool $isTaught): array
    {
        /** @var SyllabusItem $item */
        $item = $node->item;

        return [
            'id' => $item->id, 'parent_id' => $item->parent_id, 'number' => $node->number, 'depth' => $node->depth, 'is_topic' => $node->isTopic, 'is_active' => $item->is_active, 'in_use' => $node->isActive,
            'title' => $item->title, 'description' => $item->description, 'objectives' => $item->objectives, 'measure' => $item->measure, 'unit_label' => $item->unit_label,
            'quantity' => $item->quantity, 'first_unit' => $item->first_unit, 'planned_from' => $item->planned_from?->toDateString(), 'planned_to' => $item->planned_to?->toDateString(),
            'periods' => $item->periods, 'prerequisite_id' => $item->prerequisite_id, 'is_taught' => $isTaught,
        ];
    }

    /**
     * The classes this syllabus may be given to: of its session and branch,
     * with their sections and subjects.
     *
     * @return list<array<string, mixed>>
     */
    private function classChoices(Syllabus $syllabus, User $user): array
    {
        if ($syllabus->is_template) {
            return [];
        }
        $places = (new Collection($this->options->classes($user)))
            ->filter(fn (array $class): bool => $class['is_active'] && in_array($syllabus->academic_session_id, $class['session_ids'], true) && ($syllabus->branch_id === null || $class['branch_id'] === $syllabus->branch_id));
        $subjects = collect(app(ClassAccess::class)->options($user))->keyBy('id');

        return array_values($places->map(fn (array $class): array => [
            'id' => $class['id'], 'name' => $class['name'], 'department_id' => $class['department_id'],
            'sections' => array_values(array_filter($class['sections'], fn (array $section): bool => $section['is_active'])), 'subjects' => $subjects->get($class['id'])['subjects'] ?? [],
        ])->all());
    }
}
