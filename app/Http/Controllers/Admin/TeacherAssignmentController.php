<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\TeacherAssignments;
use App\Services\Academics\TeacherRoles;
use App\Services\Academics\TeacherWorkload;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Who teaches what: the work of every teacher, the open roles and the history. */
class TeacherAssignmentController extends Controller
{
    use ActsInMadrasa;

    public function __construct(
        private readonly TeacherAssignments $teachers,
        private readonly TeacherRoles $roles,
        private readonly StudentAccess $access,
    ) {}

    public function index(Request $request, TeacherWorkload $workload, AcademicOptions $options, ClassAccess $classes): Response
    {
        Gate::authorize('viewAny', User::class);
        $user = $this->user($request);
        $branchId = $this->access->branchLimit($user);
        $view = in_array($wanted = $this->text($request, 'view', 10), ['workload', 'history'], true) ? $wanted : 'classes';
        $filters = [
            'teacher_id' => $this->number($request, 'teacher_id'),
            'class_id' => $this->number($request, 'class_id'),
            'role' => in_array($role = $this->text($request, 'role', 20), TeacherAssignment::ROLES, true) ? $role : '',
        ];
        $visible = $classes->query($user);

        return Inertia::render('admin/teacher-assignments', [
            'view' => $view,
            'filters' => $filters,
            // Beside each class the office sees how much a teacher already has.
            'workload' => $view === 'history' ? null : $workload->rows($branchId),
            'board' => $view === 'classes' ? $workload->board((clone $visible)->active()->pluck('classes.id')->all()) : null,
            'history' => $view === 'history' ? TeacherAssignment::query()
                ->whereIn('class_id', (clone $visible)->select('classes.id'))
                ->with(['teacher:id,name', 'class:id,name', 'section:id,name', 'subject:id,name'])
                ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->where('user_id', $filters['teacher_id']))
                ->when($filters['class_id'] !== '', fn (Builder $query) => $query->where('class_id', $filters['class_id']))
                ->when($filters['role'] !== '', fn (Builder $query) => $query->where('role', $filters['role']))
                ->orderByDesc('started_on')->orderByDesc('id')->paginate(25)->withQueryString()
                ->through(AcademicPresenter::assignment(...)) : null,
            'classes' => $options->classes($user, archived: $view === 'history'),
            'academicSessions' => $options->sessions(),
            'departments' => $options->departments(),
            'staffUsers' => $this->teachers->options($branchId),
            'canManage' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    /** Gives a role to a teacher, or takes it away when no teacher is chosen. */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            'role' => ['required', Rule::in(TeacherRoles::NAMED)],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'section_id' => ['required_if:role,section_teacher,assistant_teacher', 'nullable', 'integer', Rule::exists('student_sections', 'id')
                ->where('tenant_id', $tenantId)->where('class_id', $request->input('class_id'))->where('is_active', true)],
            'subject_id' => ['required_if:role,subject_teacher', 'nullable', 'integer', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'user_id' => ['nullable', 'integer'],
        ]);
        $teacherId = isset($data['user_id']) ? (int) $data['user_id'] : null;
        $id = fn (string $field): ?int => isset($data[$field]) ? (int) $data[$field] : null;
        $this->roles->set((string) $data['role'], (int) $data['class_id'], $id('section_id'), $id('subject_id'), $teacherId, $this->user($request));

        return back()->with('success', $teacherId === null ? __('The role is free now.') : __('Teacher assigned.'));
    }

    /** One teacher, in several classes, sections and subjects at once. */
    public function assign(Request $request): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $data = $request->validate([
            'role' => ['required', Rule::in(TeacherAssignment::ROLES)],
            'user_id' => ['required', 'integer'],
            'places' => ['required', 'array', 'min:1', 'max:50'],
            'places.*.class_id' => ['required', 'integer', 'distinct', Rule::exists('classes', 'id')->where('tenant_id', $this->tenant()->id)->where('is_active', true)],
            'places.*.section_ids' => ['nullable', 'array', 'max:50'],
            'places.*.section_ids.*' => ['integer'],
            'places.*.subject_ids' => ['nullable', 'array', 'max:50'],
            'places.*.subject_ids.*' => ['integer'],
            // Set once the office has seen who has the work now.
            'replace' => ['sometimes', 'boolean'],
        ], ['places.required' => __('Choose at least one class.')]);
        $ids = fn (mixed $list): array => array_values(array_unique(array_map(intval(...), (array) $list)));

        $count = $this->roles->give((string) $data['role'], (int) $data['user_id'], array_values(array_map(fn (array $place): array => [
            'class_id' => (int) $place['class_id'], 'section_ids' => $ids($place['section_ids'] ?? []), 'subject_ids' => $ids($place['subject_ids'] ?? []),
        ], $data['places'])), $request->boolean('replace'), $this->user($request));

        return back()->with('success', __('Teacher assigned in :count places.', ['count' => $count]));
    }

    /** Takes away the plain right to work in a class. Roles are taken away on the board. */
    public function withdraw(Request $request, MadrasaClass $class, User $teacher): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $this->teachers->removeExtraTeacher($class, $teacher->id, $this->user($request));

        return back()->with('success', __('The role is free now.'));
    }
}
