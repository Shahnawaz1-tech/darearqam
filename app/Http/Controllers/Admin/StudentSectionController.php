<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Academics\SaveSectionRequest;
use App\Models\MadrasaClass;
use App\Models\SectionSubject;
use App\Models\Student;
use App\Models\StudentPlacement;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Services\Academics\AcademicLog;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\ClassParts;
use App\Services\Academics\StudentPlacements;
use App\Services\Academics\TeacherAssignments;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentSectionController extends Controller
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
        $tenantId = $this->tenant()->id;
        $user = $this->user($request);
        $branchId = $this->access->branchLimit($user);
        $validated = $request->validate([
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
        ]);
        if ($branchId !== null && isset($validated['branch_id']) && (int) $validated['branch_id'] !== $branchId) {
            abort(404);
        }
        $filters = [
            'search' => $this->text($request, 'search'),
            'class_id' => $this->number($request, 'class_id'),
            'academic_session_id' => $this->number($request, 'academic_session_id'),
            'department_id' => $this->number($request, 'department_id'),
            'branch_id' => $this->number($request, 'branch_id'),
            'teacher_id' => $this->number($request, 'teacher_id'),
            'status' => in_array($status = $this->text($request, 'status', 10), ['active', 'inactive', 'archived'], true) ? $status : '',
        ];
        $sortColumns = [
            'id' => 'student_sections.id',
            'name' => 'student_sections.name',
            'code' => 'student_sections.code',
            'class' => 'student_sections.class_id',
            'status' => 'student_sections.is_active',
            'created_at' => 'student_sections.created_at',
            'sort_order' => 'student_sections.sort_order',
        ];
        $sort = $this->text($request, 'sort', 20);
        $filters['sort'] = array_key_exists($sort, $sortColumns) ? $sort : 'class';
        $direction = $this->text($request, 'direction', 4);
        $filters['direction'] = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';

        $sections = AcademicPresenter::withStatus(StudentSection::query(), $filters['status'])
            ->with(['class:id,name,academic_session_id,session,branch_id,department_id', 'class.academicSession:id,name', 'class.department', 'teacher:id,name', 'assistantTeacher:id,name'])
            ->withCount(['students', 'students as active_students_count' => fn (Builder $query) => $query->where('status', 'active')])
            ->when($branchId !== null, fn (Builder $query) => $this->access->scopeSections($query, (int) $branchId))
            ->when($filters['class_id'] !== '', fn (Builder $query) => $query->where('class_id', $filters['class_id']))
            ->when($filters['branch_id'] !== '', fn (Builder $query) => $this->access->scopeSections($query, (int) $filters['branch_id']))
            ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->where('teacher_id', $filters['teacher_id'])->orWhere('assistant_teacher_id', $filters['teacher_id'])))
            ->when($filters['department_id'] !== '', fn (Builder $query) => $query->whereHas('class', fn (Builder $class) => $class->where('department_id', $filters['department_id'])))
            ->when($filters['academic_session_id'] !== '', fn (Builder $query) => $query->whereHas('class', fn (Builder $class) => $class
                ->where(fn (Builder $session) => $session->where('academic_session_id', $filters['academic_session_id'])
                    ->orWhereHas('academicSessions', fn (Builder $other) => $other->whereKey($filters['academic_session_id'])))))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', $this->like($filters['search']))->orWhere('code', 'like', $this->like($filters['search']))
                ->orWhere('room_number', 'like', $this->like($filters['search']))))
            ->orderBy($sortColumns[$filters['sort']], $filters['direction'])
            ->when($filters['sort'] === 'class', fn (Builder $query) => $query->orderBy('student_sections.sort_order')->orderBy('student_sections.name'))
            ->orderBy('student_sections.id')
            ->paginate(20)->withQueryString();

        return Inertia::render('admin/sections', [
            'sections' => $sections->through($this->row(...)),
            'classes' => $this->options->classes($user, archived: true),
            'branches' => $this->options->branches($user),
            'departments' => $this->options->departments(),
            'staffUsers' => $this->teachers->options($branchId),
            'academicSessions' => $this->options->sessions(),
            'filters' => $filters,
            'canManage' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', MadrasaClass::class);

        return $this->form(null, $request);
    }

    public function edit(Request $request, StudentSection $section): Response
    {
        Gate::authorize('update', $section->class);

        return $this->form($section, $request);
    }

    public function show(Request $request, StudentSection $section): Response
    {
        $this->authorizeView($request, $section);
        $user = $this->user($request);
        $search = $this->text($request, 'search');
        $students = $this->access->scopeStudents($user)->where('students.section_id', $section->id)->where('students.status', 'active');
        // The list holds only students this person may see, so this is what
        // StudentPolicy::manageAcademic says about each of them. Saving asks the policy itself.
        $mayMove = $user->isMadrasaAdmin() || $user->isBranchAdmin();

        return Inertia::render('admin/section', [
            'section' => $this->row($section->load(['class.academicSession', 'class.department', 'teacher:id,name', 'assistantTeacher:id,name'])
                ->loadCount(['students', 'students as active_students_count' => fn (Builder $query) => $query->where('status', 'active')])),
            'students' => (clone $students)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->where('students.name', 'like', $this->like($search))->orWhere('students.roll_number', 'like', $this->like($search))
                    ->orWhere('students.admission_number', 'like', $this->like($search))))
                ->orderBy('students.name')->orderBy('students.id')->paginate(50)->withQueryString()
                ->through(fn (Student $student): array => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'father' => $student->father_name,
                    'number' => $student->roll_number,
                    'can_move' => $mayMove,
                ]),
            // Other sections of the class that can take students.
            'others' => StudentSection::query()->where('class_id', $section->class_id)->whereKeyNot($section->id)->where('is_active', true)
                ->withCount(['students as taken' => fn (Builder $query) => $query->where('status', 'active')])
                ->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (StudentSection $other): array => [
                    'id' => $other->id, 'name' => $other->name,
                    'seats' => $other->capacity === null ? null : max(0, $other->capacity - (int) $other->getAttribute('taken')),
                ]),
            'teachers' => TeacherAssignment::query()->where('section_id', $section->id)->with(['teacher:id,name', 'section:id,name', 'subject:id,name', 'class:id,name'])
                ->orderByRaw('ended_on is not null')->orderByDesc('started_on')->orderByDesc('id')->limit(30)->get()
                ->map(AcademicPresenter::assignment(...)),
            'moves' => StudentPlacement::query()->with(AcademicPresenter::PLACEMENT_WITH)
                ->where(fn (Builder $query) => $query->where('from_section_id', $section->id)->orWhere('to_section_id', $section->id))
                ->whereIn('student_id', $this->access->scopeStudents($user)->select('students.id'))
                ->latest('id')->limit(15)->get()->map(AcademicPresenter::placement(...)),
            'filters' => ['search' => $search],
            'canManage' => $section->class !== null && Gate::allows('update', $section->class),
            'canOverride' => $user->isMadrasaAdmin(),
        ]);
    }

    public function store(SaveSectionRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $this->user($request);
        $section = DB::transaction(function () use ($validated, $user): StudentSection {
            $class = MadrasaClass::query()->findOrFail((int) $validated['class_id']);
            $section = StudentSection::create([...$validated, 'sort_order' => $validated['sort_order'] ?? $this->parts->lastOf($class) + 1]);
            $this->teachers->syncMany([$section->class_id], $user);
            $this->log->record('created', $section, $user);

            return $section;
        });

        // The office often adds several, one after the other.
        return ($request->boolean('another')
            ? to_route('admin.sections.create', ['class_id' => $section->class_id])
            : to_route('admin.sections.show', $section))->with('success', __('Section created.'));
    }

    public function update(SaveSectionRequest $request, StudentSection $section): RedirectResponse
    {
        $validated = $request->validated();
        $user = $this->user($request);
        $classBefore = $section->class_id;
        DB::transaction(function () use ($section, $validated, $user, $classBefore): void {
            $section->update([...$validated, 'sort_order' => $validated['sort_order'] ?? $section->sort_order]);
            $changed = array_values(array_diff(array_keys($section->getChanges()), ['updated_at']));
            if ($section->class_id !== $classBefore) {
                // The other class has other subjects.
                SectionSubject::query()->where('section_id', $section->id)->delete();
            }
            $this->teachers->syncMany([$classBefore, (int) $section->class_id], $user);
            $this->log->record('updated', $section->unsetRelation('class'), $user, ['changed' => $changed]);
        });

        return to_route('admin.sections.show', $section)->with('success', __('Section updated.'));
    }

    /**
     * Puts a section away. With students in it, the user must confirm that they
     * know: the students stay in it until they are moved.
     */
    public function archive(Request $request, StudentSection $section): RedirectResponse
    {
        Gate::authorize('update', $section->class);
        $request->validate(['confirmed' => ['boolean']]);
        $user = $this->user($request);
        DB::transaction(function () use ($request, $section, $user): void {
            $section = StudentSection::query()->whereKey($section->id)->lockForUpdate()->firstOrFail();
            $students = $section->students()->where('status', 'active')->count();
            if ($students > 0 && ! $request->boolean('confirmed')) {
                throw ValidationException::withMessages(['confirmed' => __(':count students are still in this section. Confirm that you want to archive it with them.', ['count' => $students])]);
            }
            $section->forceFill(['is_active' => false, 'archived_at' => now()])->save();
            $this->teachers->syncMany([$section->class_id], $user);
            $this->log->record('archived', $section, $user, ['students' => $students]);
        });

        return back()->with('success', __('The section is in the archive.'));
    }

    public function restore(Request $request, StudentSection $section): RedirectResponse
    {
        Gate::authorize('update', $section->class);
        $user = $this->user($request);
        DB::transaction(function () use ($section, $user): void {
            $section->forceFill(['is_active' => true])->save();
            $this->teachers->syncMany([$section->class_id], $user);
            $this->log->record('restored', $section, $user);
        });

        return back()->with('success', __('The section is in use again.'));
    }

    /** Moves chosen students to another section of the same class. */
    public function moveStudents(Request $request, StudentSection $section, StudentPlacements $placements): RedirectResponse
    {
        $this->authorizeView($request, $section);
        $user = $this->user($request);
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer', 'distinct'],
            'section_id' => ['required', 'integer', Rule::notIn([$section->id]), Rule::exists('student_sections', 'id')
                ->where('tenant_id', $this->tenant()->id)->where('class_id', $section->class_id)->where('is_active', true)],
            'reason' => ['nullable', 'string', 'max:255'],
            'capacity_override' => ['nullable', 'boolean'],
        ]);
        $ids = array_map(intval(...), $data['student_ids']);

        DB::transaction(function () use ($ids, $data, $section, $placements, $user): void {
            $students = Student::query()->whereKey($ids)->where('section_id', $section->id)->where('status', 'active')->orderBy('id')->get();
            if ($students->count() !== count($ids)) {
                throw ValidationException::withMessages(['student_ids' => __('Some of these students are not in this section any more. Load the page again.')]);
            }
            $batch = (string) Str::uuid();
            foreach ($students as $student) {
                Gate::authorize('manageAcademic', $student);
                $placements->changeSection($student, (int) $data['section_id'], $user, [
                    'reason' => $data['reason'] ?? null, 'override' => (bool) ($data['capacity_override'] ?? false), 'batch' => $batch,
                ]);
            }
        });

        return back()->with('success', __('Students moved: :count.', ['count' => count($ids)]));
    }

    public function destroy(Request $request, StudentSection $section): RedirectResponse
    {
        Gate::authorize('delete', $section->class);
        $this->refuseIf(
            Student::withTrashed()->where('section_id', $section->id)->exists() || $section->enrollments()->exists() || $section->attendances()->exists()
                || StudentPlacement::query()->where(fn (Builder $query) => $query->where('from_section_id', $section->id)->orWhere('to_section_id', $section->id))->exists()
                || DB::table('timetable_slots')->where('section_id', $section->id)->exists()
                || DB::table('syllabus_assignments')->where('section_id', $section->id)->exists()
                || DB::table('teaching_entries')->where('section_id', $section->id)->exists()
                || DB::table('exam_sections')->where('section_id', $section->id)->exists(),
            __('This section cannot be deleted while students, enrollment history, timetable, exams or attendance records are assigned. Archive it instead.'),
        );
        $limits = Subject::sectionsByClass([$section->class_id])[$section->class_id] ?? [];
        $this->refuseIf(in_array([$section->id], $limits, true), __('A subject is taught only in this section. Change that subject first.'));

        $user = $this->user($request);
        DB::transaction(function () use ($section, $user): void {
            $this->log->record('deleted', $section, $user);
            $classId = $section->class_id;
            $section->delete();
            $this->teachers->syncMany([$classId], $user);
        });

        return to_route('admin.sections.index')->with('success', __('Section deleted.'));
    }

    private function authorizeView(Request $request, StudentSection $section): void
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $branchId = $this->access->branchLimit($this->user($request));
        abort_unless($branchId === null || $this->access->scopeSections(StudentSection::query(), $branchId)->whereKey($section->id)->exists(), 403);
    }

    private function form(?StudentSection $section, Request $request): Response
    {
        return Inertia::render('admin/section-form', [
            'section' => $section === null ? null : [
                ...$this->row($section->load(['class.academicSession', 'class.department', 'teacher', 'assistantTeacher'])
                    ->loadCount(['students', 'students as active_students_count' => fn (Builder $query) => $query->where('status', 'active')])),
                'class_fixed' => $section->hasHistory(),
            ],
            'defaults' => ['class_id' => $this->number($request, 'class_id')],
            'classes' => $this->options->classes($this->user($request), archived: $section !== null),
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'staffUsers' => $this->teachers->options(),
        ]);
    }

    /** @return array<string, mixed> */
    private function row(StudentSection $section): array
    {
        $active = (int) $section->getAttribute('active_students_count');

        return [
            'id' => $section->id,
            'name' => $section->name,
            'code' => $section->code,
            'class_id' => $section->class_id,
            'class_name' => $section->class?->name,
            'class_session' => $section->class?->academicSession->name ?? $section->class?->session,
            'department_name' => $section->class?->department?->localName(),
            'branch_id' => $section->branch_id,
            'teacher_id' => $section->teacher_id,
            'teacher_name' => $section->teacher?->name,
            'assistant_teacher_id' => $section->assistant_teacher_id,
            'assistant_teacher_name' => $section->assistantTeacher?->name,
            'room_number' => $section->room_number,
            'capacity' => $section->capacity,
            'seats_left' => $section->capacity === null ? null : max(0, $section->capacity - $active),
            'description' => $section->description,
            'sort_order' => $section->sort_order,
            'is_active' => $section->is_active,
            'status' => AcademicPresenter::status($section),
            'created_at' => $section->created_at?->toDateString(),
            'students_count' => (int) $section->getAttribute('students_count'),
            'active_students_count' => $active,
        ];
    }
}
