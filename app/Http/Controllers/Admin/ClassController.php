<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Academics\SaveClassRequest;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\Branch;
use App\Models\FeeStructure;
use App\Models\MadrasaClass;
use App\Models\SectionSubject;
use App\Models\Student;
use App\Models\StudentPlacement;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusTarget;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Academics\AcademicLog;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\ClassParts;
use App\Services\Academics\TeacherAssignments;
use App\Services\BranchService;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClassController extends Controller
{
    use ActsInMadrasa;

    public function __construct(
        private readonly TeacherAssignments $teachers,
        private readonly AcademicLog $log,
        private readonly AcademicOptions $options,
        private readonly StudentAccess $access,
        private readonly ClassParts $parts,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $user = $this->user($request);
        $branchId = $this->access->branchLimit($user);
        $filters = [
            'search' => $this->text($request, 'search'),
            'academic_session_id' => $this->number($request, 'academic_session_id'),
            'department_id' => $this->number($request, 'department_id'),
            'branch_id' => $branchId === null ? $this->number($request, 'branch_id') : '',
            'teacher_id' => $this->number($request, 'teacher_id'),
            'status' => in_array($status = $this->text($request, 'status', 10), ['active', 'inactive', 'archived'], true) ? $status : '',
        ];
        $sortColumns = [
            'id' => 'classes.id',
            'name' => 'classes.name',
            'code' => 'classes.code',
            'session' => 'classes.session',
            'status' => 'classes.is_active',
            'created_at' => 'classes.created_at',
            'sort_order' => 'classes.sort_order',
        ];
        $sort = $this->text($request, 'sort', 20);
        $filters['sort'] = array_key_exists($sort, $sortColumns) ? $sort : 'sort_order';
        $direction = $this->text($request, 'direction', 4);
        $filters['direction'] = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';

        $classes = AcademicPresenter::withStatus(MadrasaClass::query(), $filters['status'])
            ->with(['academicSession', 'department', 'branch:id,name', 'classTeacher:id,name'])
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', $this->like($filters['search']))->orWhere('code', 'like', $this->like($filters['search']))))
            ->when($filters['academic_session_id'] !== '', fn (Builder $query) => $query->where(fn (Builder $session) => $session
                ->where('academic_session_id', $filters['academic_session_id'])
                ->orWhereHas('academicSessions', fn (Builder $other) => $other->whereKey($filters['academic_session_id']))))
            ->when($filters['department_id'] !== '', fn (Builder $query) => $query->where('department_id', $filters['department_id']))
            ->when($filters['branch_id'] !== '', fn (Builder $query) => $query->where('branch_id', $filters['branch_id']))
            ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->whereIn('id', DB::table('teacher_class')
                ->where('tenant_id', $this->tenant()->id)->where('user_id', $filters['teacher_id'])->select('class_id')))
            ->withCount([
                'enrollments as students_count' => fn (Builder $query) => $query->where('status', 'active')
                    ->whereHas('student', fn (Builder $student) => $student->where('status', 'active')),
                'sections' => fn (Builder $query) => $query->whereNull('archived_at'),
            ])
            ->orderBy($sortColumns[$filters['sort']], $filters['direction'])
            ->when($filters['sort'] === 'sort_order', fn (Builder $query) => $query->orderByDesc('classes.created_at'))
            ->orderByDesc('classes.id')
            ->paginate(20)->withQueryString();
        $extras = $this->extras($classes->getCollection()->modelKeys());

        return Inertia::render('admin/classes', [
            'classes' => $classes->through(fn (MadrasaClass $class): array => [...$this->row($class), ...$extras->get($class->id, ['subject_ids' => [], 'teacher_ids' => []])]),
            'filters' => $filters,
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'branches' => $this->options->branches($user),
            'staffUsers' => $this->teachers->options($branchId),
            'canManage' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', MadrasaClass::class);

        return $this->form(null, $request);
    }

    public function edit(Request $request, MadrasaClass $class): Response
    {
        Gate::authorize('update', $class);

        return $this->form($class, $request);
    }

    public function show(Request $request, MadrasaClass $class, ClassAccess $classes): Response
    {
        Gate::authorize('view', $class);
        $class->load(['academicSession', 'department', 'branch:id,name', 'classTeacher:id,name']);
        $user = $this->user($request);
        $search = $this->text($request, 'search');
        $sectionId = $this->number($request, 'section_id');
        $activeStudents = fn (): Builder => $this->access->scopeStudents($user)->where('students.class_id', $class->id)->where('students.status', 'active');
        $perSection = $activeStudents()->selectRaw('section_id, count(*) as total')->groupBy('section_id')->pluck('total', 'section_id');

        return Inertia::render('admin/class', [
            'class' => [...$this->row($class), 'student_count' => (int) $perSection->sum()],
            'sections' => $class->sections()->with(['teacher:id,name', 'assistantTeacher:id,name'])
                ->orderByRaw('archived_at is not null')->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (StudentSection $section): array => [
                    'id' => $section->id,
                    'name' => $section->name,
                    'code' => $section->code,
                    'room' => $section->room_number,
                    'teacher' => $section->teacher?->name,
                    'assistant' => $section->assistantTeacher?->name,
                    'capacity' => $section->capacity,
                    'students' => (int) ($perSection[$section->id] ?? 0),
                    'status' => AcademicPresenter::status($section),
                ]),
            'withoutSection' => (int) ($perSection[''] ?? 0),
            'subjects' => $classes->subjects($class->id)->with('teacher:id,name')->get()
                ->map(fn (Subject $subject): array => [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'code' => $subject->code,
                    'teacher' => $subject->teacher?->name,
                    'periods' => $subject->weekly_periods,
                    'compulsory' => $subject->is_compulsory,
                    'shared' => $subject->class_id !== $class->id,
                ]),
            'teachers' => TeacherAssignment::query()->where('class_id', $class->id)->with(['teacher:id,name', 'section:id,name', 'subject:id,name', 'class:id,name'])
                ->orderByRaw('ended_on is not null')->orderByDesc('started_on')->orderByDesc('id')->limit(50)->get()
                ->map(AcademicPresenter::assignment(...)),
            'students' => $activeStudents()->with('section:id,name')
                ->when($sectionId !== '', fn (Builder $query) => $query->where('students.section_id', $sectionId))
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->where('students.name', 'like', $this->like($search))->orWhere('students.roll_number', 'like', $this->like($search))
                    ->orWhere('students.admission_number', 'like', $this->like($search))))
                ->orderBy('students.name')->orderBy('students.id')->paginate(25)->withQueryString()
                ->through(fn (Student $student): array => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'father' => $student->father_name,
                    'number' => $student->roll_number,
                    'section' => $student->section?->name,
                ]),
            'filters' => ['search' => $search, 'section_id' => $sectionId],
            'activities' => AcademicPresenter::activitiesOf('class', $class->id),
            'can' => ['manage' => Gate::allows('update', $class), 'subjects' => Gate::allows('create', Subject::class)],
        ]);
    }

    public function store(SaveClassRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $this->user($request);
        $class = DB::transaction(function () use ($validated, $user): MadrasaClass {
            $session = AcademicSession::query()->findOrFail((int) $validated['academic_session_id']);
            $class = MadrasaClass::create([
                ...$this->fields($validated),
                'branch_id' => $validated['branch_id'] ?? null,
                'session' => $session->name,
                'academic_session_id' => $session->id,
                'is_active' => $validated['is_active'] ?? true,
            ]);
            $this->linkSession($class, $session->id, null);
            $this->log->record('created', $class, $user);
            $this->assign($class, $validated, $user);

            return $class;
        });

        return to_route('admin.classes.show', $class)->with('success', __('Class created.'));
    }

    public function update(SaveClassRequest $request, MadrasaClass $class, BranchService $branches): RedirectResponse
    {
        $validated = $request->validated();
        $user = $this->user($request);
        $before = $class->academicSession?->id;
        DB::transaction(function () use ($class, $validated, $user, $before, $branches): void {
            $session = AcademicSession::query()->findOrFail((int) $validated['academic_session_id']);
            $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;
            if ($branchId !== $class->branch_id) {
                // Its sections and students go with it, or the branch would see half a class.
                $branches->moveClass($class, $branchId === null ? null : Branch::query()->findOrFail($branchId), $user);
            }
            $class->update([
                ...$this->fields($validated, $class),
                'session' => $session->name,
                'academic_session_id' => $session->id,
                'is_active' => $validated['is_active'] ?? $class->is_active,
            ]);
            $changed = array_values(array_diff(array_keys($class->getChanges()), ['updated_at']));
            $this->linkSession($class, $session->id, $before);
            $this->assign($class, $validated, $user);
            $this->log->record('updated', $class, $user, ['changed' => $changed]);
        });

        return to_route('admin.classes.show', $class)->with('success', __('Class updated.'));
    }

    /** Puts a class away. Its records stay; nobody can be placed in it any more. */
    public function archive(Request $request, MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('update', $class);
        $user = $this->user($request);
        DB::transaction(function () use ($class, $user): void {
            $class = MadrasaClass::query()->whereKey($class->id)->lockForUpdate()->firstOrFail();
            $students = $class->students()->where('status', 'active')->count();
            if ($students > 0) {
                throw ValidationException::withMessages(['class' => __(':count students are still in this class. Promote or transfer them first.', ['count' => $students])]);
            }
            $class->forceFill(['is_active' => false, 'archived_at' => now()])->save();
            $this->teachers->sync($class, $user);
            $this->log->record('archived', $class, $user);
        });

        return back()->with('success', __('The class is in the archive.'));
    }

    public function restore(Request $request, MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('update', $class);
        $user = $this->user($request);
        DB::transaction(function () use ($class, $user): void {
            $class->forceFill(['is_active' => true])->save();
            $this->teachers->sync($class, $user);
            $this->log->record('restored', $class, $user);
        });

        return back()->with('success', __('The class is in use again.'));
    }

    public function destroy(Request $request, MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('delete', $class);
        $this->refuseIf(
            Student::withTrashed()->where('class_id', $class->id)->exists()
                || $class->enrollments()->exists()
                || StudentPlacement::query()->where(fn (Builder $query) => $query->where('from_class_id', $class->id)->orWhere('to_class_id', $class->id))->exists()
                || AdmissionApplication::query()->where('class_id', $class->id)->exists()
                || FeeStructure::query()->where('class_id', $class->id)->exists()
                || $class->sections()->exists()
                || $class->subjects()->exists()
                || $class->assignedSubjects()->exists()
                || SyllabusTarget::query()->where('class_id', $class->id)->exists()
                || SyllabusAssignment::query()->where('class_id', $class->id)->exists()
                || $class->exams()->exists()
                || $class->attendances()->exists(),
            __('This class cannot be deleted while students, sections, subjects or history belong to it. Archive it instead.'),
        );

        DB::transaction(function () use ($class, $request): void {
            $this->log->record('deleted', $class, $this->user($request));
            $class->delete();
        });

        return to_route('admin.classes.index')->with('success', __('Class deleted.'));
    }

    /** @return array<int, array<string, mixed>> */
    public function subjects(MadrasaClass $class): array
    {
        Gate::authorize('view', $class);

        return $class->assignedSubjects()
            ->active()
            ->orderBy('subjects.name')
            ->get(['subjects.id', 'subjects.name', 'subjects.code'])
            ->toArray();
    }

    private function form(?MadrasaClass $class, Request $request): Response
    {
        $extras = $class === null ? null : $this->extras([$class->id], manualTeachers: true)->get($class->id);

        return Inertia::render('admin/class-form', [
            'class' => $class === null ? null : [
                ...$this->row($class->load(['academicSession', 'department', 'branch', 'classTeacher'])
                    ->loadCount(['sections' => fn (Builder $query) => $query->whereNull('archived_at'), 'students' => fn (Builder $query) => $query->where('status', 'active')])),
                ...($extras ?? ['subject_ids' => [], 'teacher_ids' => []]),
                'session_fixed' => $class->hasHistory(),
            ],
            'defaults' => [
                'academic_session_id' => $this->number($request, 'academic_session_id'),
                'department_id' => $this->number($request, 'department_id'),
                'branch_id' => $this->number($request, 'branch_id'),
            ],
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departmentsWithStudy(),
            'branches' => $this->options->branches($this->user($request)),
            'staffUsers' => $this->teachers->options(),
            'types' => SaveClassRequest::TYPES,
            // The names already used, to say at once when one is taken and to offer those of other years.
            'knownClasses' => MadrasaClass::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'session', 'academic_session_id', 'department_id', 'branch_id', 'archived_at'])
                ->map(fn (MadrasaClass $other): array => [
                    'id' => $other->id, 'name' => $other->name, 'department_id' => $other->department_id, 'branch_id' => $other->branch_id,
                    'academic_session_id' => $other->academic_session_id ?? $this->options->sessionNamed($other->session)?->id,
                    'archived' => $other->archived_at !== null,
                ]),
            'sections' => $class === null ? [] : $class->sections()->with('teacher:id,name')
                ->withCount(['students as taken' => fn (Builder $query) => $query->where('status', 'active')])
                ->orderByRaw('archived_at is not null')->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (StudentSection $section): array => [
                    'id' => $section->id, 'name' => $section->name, 'teacher' => $section->teacher?->name, 'capacity' => $section->capacity,
                    'students' => (int) $section->getAttribute('taken'), 'status' => AcademicPresenter::status($section),
                ]),
            // Subjects of this and other classes that can also be taught here.
            'subjects' => Subject::query()->whereNull('archived_at')->with(['class:id,name,branch_id,department_id,session,archived_at', 'teacher:id,name'])->orderBy('sort_order')->orderBy('name')->get()
                ->filter(fn (Subject $subject): bool => $subject->class_id === $class?->id || $subject->class->archived_at === null)
                ->map(fn (Subject $subject): array => [
                    'id' => $subject->id, 'name' => $subject->name, 'code' => $subject->code, 'class_id' => $subject->class_id,
                    'class' => $subject->class->name, 'session' => $subject->class->session, 'branch_id' => $subject->class->branch_id,
                    'department_id' => $subject->class->department_id, 'teacher' => $subject->teacher?->name, 'periods' => $subject->weekly_periods,
                ])->values(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function fields(array $validated, ?MadrasaClass $class = null): array
    {
        return [
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'description' => $validated['description'] ?? null,
            'capacity' => $validated['capacity'] ?? null,
            'type' => $validated['type'],
            'department_id' => $validated['department_id'],
            // Fields a shorter form does not send stay as they are.
            'class_teacher_id' => array_key_exists('class_teacher_id', $validated) ? $validated['class_teacher_id'] : $class?->class_teacher_id,
            'sort_order' => $validated['sort_order'] ?? $class->sort_order ?? 0,
        ];
    }

    /** @param array<string, mixed> $validated */
    private function assign(MadrasaClass $class, array $validated, User $by): void
    {
        if (array_key_exists('subject_ids', $validated)) {
            // The class's own subjects cannot be taken from it here, only shared ones.
            $wanted = Subject::query()->whereKey($validated['subject_ids'])->pluck('id')->merge($class->subjects()->pluck('id'))->unique();
            DB::table('class_subject')->where('tenant_id', $class->tenant_id)->where('class_id', $class->id)->whereNotIn('subject_id', $wanted)->delete();
            SectionSubject::query()->whereIn('section_id', $class->sections()->select('id'))->whereNotIn('subject_id', $wanted)->delete();
            foreach ($wanted as $subjectId) {
                DB::table('class_subject')->insertOrIgnore([
                    'tenant_id' => $class->tenant_id, 'class_id' => $class->id, 'subject_id' => $subjectId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        $this->parts->addSections($class, $validated['sections'] ?? [], $by);
        $this->parts->addSubjects($class, $validated['new_subjects'] ?? [], $by);
        if (array_key_exists('teacher_ids', $validated)) {
            $this->teachers->setExtraTeachers($class, array_values(array_unique(array_map(intval(...), $validated['teacher_ids']))));
        }
        $this->teachers->sync($class, $by);
    }

    private function linkSession(MadrasaClass $class, int $sessionId, ?int $before): void
    {
        if ($before !== null && $before !== $sessionId) {
            DB::table('class_academic_session')->where('tenant_id', $class->tenant_id)->where('class_id', $class->id)->where('academic_session_id', $before)->delete();
        }
        DB::table('class_academic_session')->insertOrIgnore([
            'tenant_id' => $class->tenant_id, 'class_id' => $class->id, 'academic_session_id' => $sessionId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Subjects and teachers of many classes at once.
     *
     * @param  array<int, int>  $classIds
     * @return Collection<int, array{subject_ids: list<int>, teacher_ids: list<int>}>
     */
    private function extras(array $classIds, bool $manualTeachers = false): Collection
    {
        $subjects = Subject::idsByClass($classIds, onlyActive: false);
        $teachers = DB::table('teacher_class')->where('tenant_id', $this->tenant()->id)->whereIn('class_id', $classIds)
            ->when($manualTeachers, fn ($query) => $query->where('is_automatic', false))
            ->distinct()->get(['class_id', 'user_id'])->groupBy('class_id');

        return collect($classIds)->mapWithKeys(fn (int $id): array => [$id => [
            'subject_ids' => $subjects->get($id, []),
            'teacher_ids' => array_values($teachers->get($id, collect())->pluck('user_id')->map(intval(...))->unique()->all()),
        ]]);
    }

    /** @return array<string, mixed> */
    private function row(MadrasaClass $class): array
    {
        $session = $class->academicSession ?? $this->options->sessionNamed($class->session);

        return [
            'id' => $class->id,
            'name' => $class->name,
            'code' => $class->code,
            'description' => $class->description,
            'capacity' => $class->capacity,
            'type' => $class->type,
            'department_id' => $class->department_id,
            'department_name' => $class->department?->localName(),
            'branch_id' => $class->branch_id,
            'branch_name' => $class->branch?->name,
            'session' => $session->name ?? $class->session,
            'academic_session_id' => $session?->id,
            'class_teacher_id' => $class->class_teacher_id,
            'class_teacher_name' => $class->classTeacher?->name,
            'sort_order' => $class->sort_order,
            'is_active' => $class->is_active,
            'status' => AcademicPresenter::status($class),
            'created_at' => $class->created_at?->toDateString(),
            'student_count' => (int) $class->getAttribute('students_count'),
            'sections_count' => (int) $class->getAttribute('sections_count'),
        ];
    }
}
