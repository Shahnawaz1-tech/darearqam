<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Academics\SaveSessionRequest;
use App\Models\AcademicSession;
use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use App\Services\Academics\AcademicLog;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\SessionCopier;
use App\Services\Academics\SessionLifecycle;
use App\Services\Academics\SessionSetup;
use App\Services\HomepageSettings;
use App\Support\ClassAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AcademicSessionController extends Controller
{
    use ActsInMadrasa;

    public function __construct(
        private readonly SessionLifecycle $lifecycle,
        private readonly SessionCopier $copier,
        private readonly SessionSetup $setup,
        private readonly HomepageSettings $settings,
        private readonly AcademicLog $log,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AcademicSession::class);

        $sortColumns = [
            'id' => 'id',
            'name' => 'name',
            'code' => 'code',
            'starts_at' => 'starts_at',
            'ends_at' => 'ends_at',
            'status' => 'is_active',
            'created_at' => 'created_at',
        ];
        $sort = $this->text($request, 'sort', 20);
        $sort = array_key_exists($sort, $sortColumns) ? $sort : 'starts_at';
        $direction = $this->text($request, 'direction', 4);
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'desc';
        $status = $this->text($request, 'status', 10);
        $status = in_array($status, ['active', 'inactive', 'archived'], true) ? $status : '';
        $filters = ['search' => $this->text($request, 'search'), 'status' => $status, 'sort' => $sort, 'direction' => $direction];

        $sessions = AcademicSession::query()
            ->withCount(['classes', 'enrollments', 'enrollments as open_places_count' => fn ($query) => $query->active()->whereHas('student')])
            ->when($filters['search'] !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', $this->like($filters['search']))
                ->orWhere('code', 'like', $this->like($filters['search']))
                ->orWhere('hijri_label', 'like', $this->like($filters['search']))))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true)->whereNull('archived_at'))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false)->whereNull('archived_at'))
            ->when($status === 'archived', fn ($query) => $query->whereNotNull('archived_at'))
            ->orderBy($sortColumns[$sort], $direction)->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (AcademicSession $session): array => $this->row($session));
        $current = AcademicSession::query()->current()->first();

        return Inertia::render('admin/academic-sessions', [
            'sessions' => $sessions,
            'filters' => $filters,
            // How far the current session is prepared.
            'setup' => $current === null ? null : $this->setup->of($current),
            ...$this->calendar(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', AcademicSession::class);

        return Inertia::render('admin/academic-session-form', [
            'session' => null,
            'otherCurrent' => AcademicSession::query()->current()->value('name'),
            'others' => $this->periods(),
            ...$this->calendar(),
        ]);
    }

    public function edit(AcademicSession $session): Response|RedirectResponse
    {
        Gate::authorize('update', $session);
        // Nothing can be saved in a closed session. Its own page has the button that opens it again.
        if ($session->closed_at !== null || $session->archived_at !== null) {
            return to_route('admin.academic-sessions.show', $session);
        }

        return Inertia::render('admin/academic-session-form', [
            'session' => $this->row($session->loadCount(['classes', 'enrollments'])),
            'otherCurrent' => AcademicSession::query()->current()->whereKeyNot($session->id)->value('name'),
            'others' => $this->periods($session),
            ...$this->calendar(),
        ]);
    }

    public function show(AcademicSession $session): Response
    {
        Gate::authorize('view', $session);
        $session->loadCount(['classes', 'enrollments']);
        $classes = $this->copier->classesOf($session)->with(['department', 'branch:id,name', 'classTeacher:id,name'])
            ->withCount(['sections as sections_count' => fn ($query) => $query->whereNull('archived_at')])
            ->orderBy('sort_order')->orderBy('name')->get();
        $students = $this->lifecycle->openPlaces($session)->selectRaw('class_id, count(*) as total')->groupBy('class_id')->pluck('total', 'class_id');
        $open = $this->lifecycle->openPlaces($session)->count();
        $others = AcademicSession::query()->whereKeyNot($session->id)->orderByDesc('starts_at')->orderByDesc('id')->get();

        return Inertia::render('admin/academic-session', [
            'session' => [...$this->row($session), 'open_places_count' => $open],
            // Nothing is prepared any more in a session that is closed.
            'setup' => $session->closed_at === null && $session->archived_at === null ? $this->setup->of($session) : null,
            ...$this->calendar(),
            'classes' => $classes->map(fn (MadrasaClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
                'code' => $class->code,
                'department' => $class->department?->localName(),
                'branch' => $class->branch?->name,
                'teacher' => $class->classTeacher?->name,
                'sections' => (int) $class->getAttribute('sections_count'),
                'students' => (int) ($students[$class->id] ?? 0),
                'capacity' => $class->capacity,
                'status' => AcademicPresenter::status($class),
            ]),
            // How the places of this session ended.
            'outcomes' => StudentEnrollment::query()
                ->where(fn ($query) => $query->where('academic_session_id', $session->id)
                    ->orWhere(fn ($old) => $old->whereNull('academic_session_id')->where('academic_year', $session->name)))
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'promotions' => StudentPlacement::query()->where('from_session_id', $session->id)->whereIn('kind', ['promoted', 'repeated', 'completed'])->count(),
            'nextSessions' => $others->filter(fn (AcademicSession $other): bool => $other->is_active && $other->closed_at === null && $other->archived_at === null)
                ->map(fn (AcademicSession $other): array => ['id' => $other->id, 'name' => $other->name])->values(),
            // Sessions whose classes can be copied into this one.
            'sources' => $others->map(fn (AcademicSession $other): array => [
                'id' => $other->id,
                'name' => $other->name,
                'classes' => $this->copier->classesOf($other)->orderBy('sort_order')->orderBy('name')->with('branch:id,name')->get()
                    ->map(fn (MadrasaClass $class): array => [
                        'id' => $class->id, 'name' => $class->name, 'branch' => $class->branch?->name,
                        'exists' => $classes->contains(fn (MadrasaClass $here): bool => $here->name === $class->name && $here->branch_id === $class->branch_id),
                    ])->values(),
            ])->filter(fn (array $source): bool => $source['classes']->isNotEmpty())->take(5)->values(),
            'activities' => AcademicPresenter::activitiesOf('session', $session->id),
        ]);
    }

    public function store(SaveSessionRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $this->user($request);
        $session = DB::transaction(function () use ($validated, $user): AcademicSession {
            $this->lifecycle->lock();
            if ($validated['is_current']) {
                AcademicSession::query()->where('is_current', true)->update(['is_current' => false]);
            }
            $session = AcademicSession::create($validated);
            $this->log->record('created', $session, $user);

            return $session;
        });

        return to_route('admin.academic-sessions.show', $session)->with('success', __('Academic session created.'));
    }

    public function update(SaveSessionRequest $request, AcademicSession $session): RedirectResponse
    {
        $validated = $request->validated();
        $user = $this->user($request);
        DB::transaction(function () use ($session, $validated, $user): void {
            $this->lifecycle->lock();
            if ($validated['is_current']) {
                AcademicSession::query()->whereKeyNot($session->id)->where('is_current', true)->update(['is_current' => false]);
            }
            $renamed = $session->name !== $validated['name'] ? $session->name : null;
            $session->update($validated);
            if ($renamed !== null) {
                $this->rename($session, $renamed);
            }
            $changed = array_values(array_diff(array_keys($session->getChanges()), ['updated_at']));
            if ($changed !== []) {
                $this->log->record('updated', $session, $user, ['changed' => $changed]);
            }
        });

        return to_route('admin.academic-sessions.show', $session)->with('success', __('Academic session updated.'));
    }

    public function current(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $this->lifecycle->makeCurrent($session, $this->user($request));

        return back()->with('success', __(':name is now the current session.', ['name' => $session->name]));
    }

    public function close(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $data = $request->validate([
            'next_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $this->tenant()->id)],
            'archive_classes' => ['boolean'],
            'confirmed' => ['accepted'],
        ]);
        $this->lifecycle->close(
            $session,
            $this->user($request),
            isset($data['next_session_id']) ? (int) $data['next_session_id'] : null,
            (bool) ($data['archive_classes'] ?? false),
        );

        return back()->with('success', __('The session is closed. Its records are kept.'));
    }

    public function reopen(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $this->lifecycle->reopen($session, $this->user($request));

        return back()->with('success', __('The session is open again.'));
    }

    public function archive(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $this->lifecycle->archive($session, $this->user($request));

        return back()->with('success', __('The session is in the archive.'));
    }

    public function restore(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $this->lifecycle->restore($session, $this->user($request));

        return back()->with('success', __('The session is back from the archive.'));
    }

    /** Copies classes of an earlier session into this one, without their students. */
    public function prepare(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $data = $request->validate([
            'from_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $this->tenant()->id)],
            'class_ids' => ['required', 'array', 'min:1', 'max:300'],
            'class_ids.*' => ['integer', 'distinct', Rule::exists('classes', 'id')->where('tenant_id', $this->tenant()->id)],
            'sections' => ['boolean'],
            'subjects' => ['boolean'],
            'teachers' => ['boolean'],
        ]);
        $done = $this->copier->copy(
            AcademicSession::query()->findOrFail((int) $data['from_session_id']),
            $session,
            array_values(array_map(intval(...), $data['class_ids'])),
            ['sections' => (bool) ($data['sections'] ?? false), 'subjects' => (bool) ($data['subjects'] ?? false), 'teachers' => (bool) ($data['teachers'] ?? false)],
            $this->user($request),
        );

        return back()->with('success', $done['classes'] === 0
            ? __('Nothing new was copied: these classes are already in the session.')
            : __('Copied: :classes classes, :sections sections, :subjects subjects.', $done));
    }

    public function destroy(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('delete', $session);
        $this->refuseIf($this->isUsed($session), __('This academic session cannot be deleted because students, classes, or enrollment history are assigned to it.'));

        DB::transaction(function () use ($session, $request): void {
            $this->log->record('deleted', $session, $this->user($request));
            $session->delete();
        });

        return to_route('admin.academic-sessions.index')->with('success', __('Academic session deleted.'));
    }

    /** @return array<int, array<string, mixed>> */
    public function options(): array
    {
        Gate::authorize('viewAny', AcademicSession::class);

        return AcademicSession::query()->active()
            ->orderByDesc('is_current')
            ->orderByDesc('starts_at')
            ->get(['id', 'name', 'code', 'is_current', 'starts_at', 'ends_at'])
            ->toArray();
    }

    /**
     * The active classes of a session that the user may work in, for a form.
     *
     * @return array<int, array<string, mixed>>
     */
    public function classes(Request $request, AcademicSession $session, ClassAccess $access): array
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        abort_unless($session->tenant_id === (int) $this->tenant()->id, 404);

        return $access->query($this->user($request))
            ->where(fn ($query) => $query->where('academic_session_id', $session->id)
                ->orWhere('session', $session->name)
                ->orWhere('session', $session->code)
                ->orWhereHas('academicSessions', fn ($other) => $other->whereKey($session->id)))
            ->active()
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'type', 'department_id'])
            ->toArray();
    }

    /** Older records find their session by its name, so the name changes there too. */
    private function rename(AcademicSession $session, string $before): void
    {
        MadrasaClass::query()->where('academic_session_id', $session->id)->where('session', $before)->update(['session' => $session->name]);
        StudentEnrollment::query()->where('academic_session_id', $session->id)->where('academic_year', $before)->update(['academic_year' => $session->name]);
        Student::withTrashed()->where('academic_session_id', $session->id)->where('academic_year', $before)->update(['academic_year' => $session->name]);
        Student::withTrashed()->where('academic_session_id', $session->id)->where('session', $before)->update(['session' => $session->name]);
        Exam::query()->where('academic_session_id', $session->id)->update(['academic_year' => mb_substr($session->name, 0, 20)]);
    }

    private function isUsed(AcademicSession $session): bool
    {
        if ($session->classes()->exists() || $session->enrollments()->exists()
            || Student::withTrashed()->where('academic_session_id', $session->id)->exists()
            || Exam::query()->where('academic_session_id', $session->id)->exists()
            || StudentPlacement::query()->where(fn ($query) => $query->where('from_session_id', $session->id)->orWhere('to_session_id', $session->id))->exists()
            || DB::table('syllabus_targets')->where('academic_year_id', $session->id)->exists()) {
            return true;
        }

        foreach (['syllabi', 'syllabus_assignments', 'class_academic_session', 'admission_applications', 'student_roll_sequences'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'academic_session_id')
                && DB::table($table)->where('academic_session_id', $session->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The day in the madrasa, and how many days its moon is away from the calculated one.
     *
     * @return array{today: string, hijriOffset: int}
     */
    private function calendar(): array
    {
        return [
            'today' => $this->today()->toDateString(),
            'hijriOffset' => (int) $this->settings->get()['prayer']['hijri_offset'],
        ];
    }

    /**
     * The other sessions and their dates, so the form can tell which years are there already.
     *
     * @return list<array{name: string, starts_at: string|null, ends_at: string|null}>
     */
    private function periods(?AcademicSession $but = null): array
    {
        return array_values(AcademicSession::query()
            ->when($but !== null, fn ($query) => $query->whereKeyNot($but?->id))
            ->orderByDesc('starts_at')->orderByDesc('id')->get(['id', 'name', 'starts_at', 'ends_at'])
            ->map(fn (AcademicSession $session): array => [
                'name' => $session->name,
                'starts_at' => $session->starts_at?->toDateString(),
                'ends_at' => $session->ends_at?->toDateString(),
            ])->all());
    }

    /** @return array<string, mixed> */
    private function row(AcademicSession $session): array
    {
        return [
            'id' => $session->id,
            'name' => $session->name,
            'code' => $session->code,
            'hijri_label' => $session->hijri_label,
            'starts_at' => $session->starts_at?->toDateString(),
            'ends_at' => $session->ends_at?->toDateString(),
            'admissions_open_at' => $session->admissions_open_at?->toDateString(),
            'admissions_close_at' => $session->admissions_close_at?->toDateString(),
            'description' => $session->description,
            'is_active' => $session->is_active,
            'is_current' => $session->is_current,
            'closed_at' => $session->closed_at?->toDateString(),
            'archived_at' => $session->archived_at?->toDateString(),
            'created_at' => $session->created_at?->toDateString(),
            'operational_status' => $session->operationalStatus(),
            'classes_count' => (int) $session->getAttribute('classes_count'),
            'enrollments_count' => (int) $session->getAttribute('enrollments_count'),
            'open_places_count' => (int) $session->getAttribute('open_places_count'),
        ];
    }
}
