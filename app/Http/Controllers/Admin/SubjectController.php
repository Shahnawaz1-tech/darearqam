<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubjectRequest;
use App\Http\Requests\Admin\UpdateSubjectRequest;
use App\Models\MadrasaClass;
use App\Models\SectionSubject;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academics\AcademicLog;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\SectionSubjects;
use App\Services\Academics\TeacherAssignments;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    use ActsInMadrasa;

    /** Tables that would lose records, or their subject, if a subject were deleted. */
    private const USED_BY = ['syllabus_targets', 'syllabus_assignments', 'timetable_slots', 'homework', 'exam_subjects', 'exam_mark_attempts', 'exam_rechecks'];

    public function __construct(
        private readonly TeacherAssignments $teachers,
        private readonly SectionSubjects $sections,
        private readonly AcademicLog $log,
        private readonly AcademicOptions $options,
        private readonly StudentAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Subject::class);
        $user = $this->user($request);
        $branchId = $this->access->branchLimit($user);
        $request->validate([
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $this->tenant()->id)],
        ]);
        $status = $this->text($request, 'status', 10);
        $kind = $this->text($request, 'kind', 10);
        $filters = [
            'search' => $this->text($request, 'search'),
            'class_id' => $this->number($request, 'class_id'),
            'academic_session_id' => $this->number($request, 'academic_session_id'),
            'department_id' => $this->number($request, 'department_id'),
            'teacher_id' => $this->number($request, 'teacher_id'),
            'kind' => in_array($kind, ['compulsory', 'optional'], true) ? $kind : '',
            'status' => in_array($status, ['active', 'inactive', 'archived'], true) ? $status : '',
        ];
        $sortColumns = [
            'id' => 'subjects.id',
            'name' => 'subjects.name',
            'code' => 'subjects.code',
            'class' => 'subjects.class_id',
            'status' => 'subjects.is_active',
            'created_at' => 'subjects.created_at',
            'sort_order' => 'subjects.sort_order',
        ];
        $sort = $this->text($request, 'sort', 20);
        $filters['sort'] = array_key_exists($sort, $sortColumns) ? $sort : 'sort_order';
        $direction = $this->text($request, 'direction', 4);
        $filters['direction'] = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';

        $subjects = AcademicPresenter::withStatus(Subject::query(), $filters['status'])
            ->with(['class:id,name,type,academic_session_id,session,branch_id', 'class.academicSession:id,name', 'classes:id,name,branch_id,session,academic_session_id', 'classes.academicSession:id,name', 'teacher:id,name', 'sectionLinks.section:id,name,class_id', 'sectionLinks.teacher:id,name'])
            ->when($branchId !== null, fn (Builder $query) => $this->taughtIn($query, fn (Builder $class) => $class->where('classes.branch_id', $branchId)))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', $this->like($filters['search']))->orWhere('code', 'like', $this->like($filters['search']))
                ->orWhere('category', 'like', $this->like($filters['search']))))
            ->when($filters['class_id'] !== '', fn (Builder $query) => $this->taughtIn($query, fn (Builder $class) => $class->where('classes.id', $filters['class_id'])))
            ->when($filters['department_id'] !== '', fn (Builder $query) => $this->taughtIn($query, fn (Builder $class) => $class->where('classes.department_id', $filters['department_id'])))
            ->when($filters['academic_session_id'] !== '', fn (Builder $query) => $this->taughtIn($query, fn (Builder $class) => $class
                ->where(fn (Builder $session) => $session->where('classes.academic_session_id', $filters['academic_session_id'])
                    ->orWhereHas('academicSessions', fn (Builder $other) => $other->whereKey($filters['academic_session_id'])))))
            ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either->where('teacher_id', $filters['teacher_id'])
                ->orWhereHas('sectionLinks', fn (Builder $link) => $link->where('teacher_id', $filters['teacher_id']))))
            ->when($filters['kind'] !== '', fn (Builder $query) => $query->where('is_compulsory', $filters['kind'] === 'compulsory'))
            ->orderBy($sortColumns[$filters['sort']], $filters['direction'])
            ->when($filters['sort'] === 'sort_order', fn (Builder $query) => $query->orderBy('subjects.name'))
            ->orderBy('subjects.id')
            ->paginate(20)->withQueryString()
            ->through(fn (Subject $subject): array => $this->row($subject, $branchId));

        return Inertia::render('admin/subjects', [
            'subjects' => $subjects,
            'classes' => $this->options->classes($user, archived: true),
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'staffUsers' => $this->teachers->options($branchId),
            'filters' => $filters,
            'canManage' => Gate::allows('create', Subject::class),
        ]);
    }

    public function show(Request $request, Subject $subject): Response
    {
        Gate::authorize('view', $subject);
        $branchId = $this->access->branchLimit($this->user($request));
        $subject->load([
            'class:id,name,type,academic_session_id,session,branch_id',
            'class.academicSession:id,name',
            'classes:id,name,branch_id,session,academic_session_id',
            'classes.academicSession:id,name',
            'teacher:id,name',
            'sectionLinks.section:id,name,class_id',
            'sectionLinks.teacher:id,name',
        ]);

        return Inertia::render('admin/subject', [
            'subject' => $this->row($subject, $branchId),
            'canManage' => Gate::allows('create', Subject::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Subject::class);

        return $this->form(null, $request);
    }

    public function edit(Request $request, Subject $subject): Response
    {
        abort_unless($this->user($request)->isMadrasaAdmin(), 403);
        Gate::authorize('update', $subject);

        return $this->form($subject, $request);
    }

    public function store(StoreSubjectRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        DB::transaction(function () use ($request, $user): void {
            $subject = Subject::create($this->fields($request->validated()));
            $this->teach($subject, $request->classIds(), $user, sections: $request->sectionIds() ?? [], teachers: $request->sectionTeachers() ?? []);
            $this->log->record('created', $subject, $user);
        });

        // The office often adds several, one after the other.
        return to_route($request->boolean('another') ? 'admin.subjects.create' : 'admin.subjects.index', ['class_id' => $request->integer('class_id')])
            ->with('success', __('Subject created.'));
    }

    public function update(UpdateSubjectRequest $request, Subject $subject): RedirectResponse
    {
        $user = $this->user($request);
        // Read before saving: the request compares with the stored subject.
        $classIds = $request->classIds();
        DB::transaction(function () use ($request, $subject, $classIds, $user): void {
            $teacherBefore = $subject->teacher_id;
            $subject->update($this->fields($request->validated(), $subject));
            $changed = array_values(array_diff(array_keys($subject->getChanges()), ['updated_at']));
            $this->teach($subject, $classIds, $user, $teacherBefore, $request->sectionIds(), $request->sectionTeachers());
            $this->log->record('updated', $subject, $user, ['changed' => $changed]);
        });

        return to_route('admin.subjects.index', ['class_id' => $subject->class_id])->with('success', __('Subject updated.'));
    }

    public function archive(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('delete', $subject);
        $this->switch($subject, false, $this->user($request));

        return back()->with('success', __('The subject is in the archive. Its marks and syllabus are kept.'));
    }

    public function restore(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('delete', $subject);
        $this->switch($subject, true, $this->user($request));

        return back()->with('success', __('The subject is in use again.'));
    }

    public function destroy(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('delete', $subject);
        $used = $subject->results()->exists() || $subject->students()->exists();
        foreach ($used ? [] : self::USED_BY as $table) {
            $used = $used || DB::table($table)->where('subject_id', $subject->id)->exists();
        }
        $this->refuseIf($used, __('This subject cannot be deleted while students, exams, syllabus, timetable or results use it. Archive it instead.'));

        $user = $this->user($request);
        DB::transaction(function () use ($subject, $user): void {
            $classIds = $this->classIdsOf($subject);
            $this->log->record('deleted', $subject, $user);
            $subject->delete();
            $this->teachers->syncMany($classIds, $user);
        });

        return to_route('admin.subjects.index')->with('success', __('Subject deleted.'));
    }

    /**
     * Subjects taught in classes like this, as their first class or shared.
     *
     * @param  Builder<Subject>  $query
     * @return Builder<Subject>
     */
    private function taughtIn(Builder $query, \Closure $class): Builder
    {
        return $query->where(fn (Builder $either) => $either->whereHas('class', $class)->orWhereHas('classes', $class));
    }

    private function switch(Subject $subject, bool $active, User $by): void
    {
        DB::transaction(function () use ($subject, $active, $by): void {
            $subject->forceFill(['is_active' => $active, 'archived_at' => $active ? null : now()])->save();
            $this->teachers->syncMany($this->classIdsOf($subject), $by);
            $this->log->record($active ? 'restored' : 'archived', $subject, $by);
        });
    }

    /**
     * The classes, sections and teachers of a subject. Other classes, sections
     * and teachers of the subject are only changed when the form says so.
     *
     * @param  list<int>  $classIds
     * @param  list<int>|null  $sections  The sections that learn it.
     * @param  array<int, int>|null  $teachers  Section => who teaches it there.
     */
    private function teach(Subject $subject, array $classIds, User $by, ?int $teacherBefore = null, ?array $sections = null, ?array $teachers = null): void
    {
        $before = $this->classIdsOf($subject);
        DB::table('class_subject')->where('tenant_id', $subject->tenant_id)->where('subject_id', $subject->id)->whereNotIn('class_id', $classIds)->delete();
        foreach ($classIds as $classId) {
            DB::table('class_subject')->insertOrIgnore([
                'tenant_id' => $subject->tenant_id, 'class_id' => $classId, 'subject_id' => $subject->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $teacherId = $subject->teacher_id === null ? null : (int) $subject->teacher_id;
        if ($teacherBefore !== null && $teacherBefore !== $teacherId) {
            DB::table('teacher_subject')->where('tenant_id', $subject->tenant_id)->where('subject_id', $subject->id)->where('teacher_id', $teacherBefore)->delete();
        }
        if ($teacherId !== null) {
            DB::table('teacher_subject')->insertOrIgnore([
                'tenant_id' => $subject->tenant_id, 'teacher_id' => $teacherId, 'subject_id' => $subject->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->sections->keepOnly($subject, $classIds);
        foreach (MadrasaClass::query()->whereKey($classIds)->get() as $class) {
            if ($sections !== null) {
                $this->sections->limitTo($subject, $class, $sections);
            }
            if ($teachers !== null) {
                $this->sections->clearTeachers($subject, $class);
            }
        }
        foreach ($teachers ?? [] as $sectionId => $other) {
            $this->sections->setTeacher($subject, $sectionId, $other);
        }
        $this->teachers->syncMany([...$before, ...$classIds], $by);
    }

    /** @return list<int> */
    private function classIdsOf(Subject $subject): array
    {
        return array_values(array_unique([(int) $subject->class_id, ...$subject->classes()->pluck('classes.id')->map(intval(...))->all()]));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function fields(array $validated, ?Subject $subject = null): array
    {
        unset($validated['class_ids'], $validated['section_ids'], $validated['section_teachers']);

        return [...$validated, 'sort_order' => $validated['sort_order'] ?? $subject->sort_order ?? 0];
    }

    private function form(?Subject $subject, Request $request): Response
    {
        return Inertia::render('admin/subject-form', [
            'subject' => $subject === null ? null : [
                ...$this->row($subject->load(['class.academicSession', 'classes', 'teacher', 'sectionLinks.section:id,name,class_id', 'sectionLinks.teacher:id,name']), null),
                'section_ids' => $subject->sectionLinks->where('is_limit', true)->pluck('section_id')->values(),
                'section_teachers' => $subject->sectionLinks->whereNotNull('teacher_id')
                    ->map(fn (SectionSubject $link): array => ['section_id' => $link->section_id, 'teacher_id' => $link->teacher_id, 'teacher_name' => $link->teacher?->name])->values(),
                'has_results' => $subject->results()->exists(),
                'has_syllabus' => $subject->syllabusTargets()->exists(),
            ],
            'defaults' => ['class_id' => $this->number($request, 'class_id')],
            'classes' => $this->options->classes($this->user($request), archived: $subject !== null),
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'staffUsers' => $this->teachers->options(),
            // What each class is taught already.
            'taught' => Subject::query()->whereNull('archived_at')->when($subject !== null, fn (Builder $query) => $query->whereKeyNot($subject?->id))
                ->with('classes:id')->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'class_id'])
                ->map(fn (Subject $other): array => ['id' => $other->id, 'name' => $other->name, 'class_ids' => array_values(array_unique([$other->class_id, ...$other->classes->modelKeys()]))]),
            // Words already used, so the same category is not written two ways.
            'categories' => Subject::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    /** @return array<string, mixed> */
    private function row(Subject $subject, ?int $branchId): array
    {
        // A branch admin is not shown the names of other branches' classes.
        $classes = $subject->classes->push($subject->class)->filter()->unique('id')
            ->when($branchId !== null, fn ($all) => $all->where('branch_id', $branchId))->sortBy('name');
        $primaryClass = $classes->firstWhere('id', $subject->class_id) ?? $classes->first();
        // Only the classes named here have their sections told.
        $links = $subject->sectionLinks->filter(fn (SectionSubject $link): bool => $classes->contains('id', $link->section->class_id))->sortBy('section.name');
        $names = $classes->pluck('name', 'id');
        $section = fn (SectionSubject $link): string => ($names->count() > 1 ? $names[$link->section->class_id].' ' : '').$link->section->name;

        return [
            'id' => $subject->id,
            // Null: all sections of its classes.
            'only_sections' => $links->contains('is_limit', true)
                ? $links->where('is_limit', true)->map($section)->values() : null,
            'other_teachers' => $links->whereNotNull('teacher_id')
                ->map(fn (SectionSubject $link): array => ['section' => $section($link), 'teacher' => $link->teacher?->name])->values(),
            'name' => $subject->name,
            'code' => $subject->code,
            'description' => $subject->description,
            'created_at' => $subject->created_at?->toDateString(),
            'category' => $subject->category,
            'weekly_periods' => $subject->weekly_periods,
            'class_id' => $subject->class_id,
            'class_ids' => $classes->pluck('id')->values(),
            'classes' => $classes->map(fn (MadrasaClass $class): array => ['id' => $class->id, 'name' => $class->name])->values(),
            'class_name' => $primaryClass?->name,
            'class_session' => $primaryClass?->academicSession?->name ?? $primaryClass?->session,
            'teacher_id' => $subject->teacher_id,
            'teacher_name' => $subject->teacher?->name,
            'is_compulsory' => $subject->is_compulsory,
            'sort_order' => $subject->sort_order,
            'is_active' => $subject->is_active,
            'status' => AcademicPresenter::status($subject),
            'total_marks' => $subject->total_marks,
            'passing_marks' => $subject->passing_marks,
            'unit_type' => $subject->unit_type,
            'total_units' => $subject->total_units,
        ];
    }
}
