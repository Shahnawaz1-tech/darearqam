<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudentSectionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $tenantId = app(TenantContext::class)->current()?->id;
        abort_unless($tenantId !== null, 403);
        $branchId = app(StudentAccess::class)->branchLimit($request->user());
        $filters = $request->validate([
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
        ]);
        if ($request->user()->isBranchAdmin() && isset($filters['branch_id']) && (int) $filters['branch_id'] !== (int) $branchId) {
            abort(404);
        }

        return Inertia::render('admin/sections', [
            'sections' => StudentSection::query()
                ->with(['class:id,name,academic_session_id,session,branch_id', 'class.academicSession:id,name', 'teacher:id,name'])
                ->withCount([
                    'students',
                    'students as active_students_count' => fn ($query) => $query->where('status', 'active'),
                ])
                ->when($branchId !== null, fn ($query) => app(StudentAccess::class)->scopeSections($query, (int) $branchId))
                ->when(isset($filters['class_id']), fn ($query) => $query->where('class_id', $filters['class_id']))
                ->when(isset($filters['branch_id']), fn ($query) => app(StudentAccess::class)->scopeSections($query, (int) $filters['branch_id']))
                ->when(isset($filters['academic_session_id']), fn ($query) => $query->whereHas('class', fn ($classQuery) => $classQuery
                    ->where('academic_session_id', $filters['academic_session_id'])
                    ->orWhereHas('academicSessions', fn ($sessionQuery) => $sessionQuery->whereKey($filters['academic_session_id']))))
                ->orderBy('class_id')->orderBy('name')->get()
                ->map(fn (StudentSection $section) => [
                    'id' => $section->id,
                    'name' => $section->name,
                    'class_id' => $section->class_id,
                    'class_name' => $section->class?->name,
                    'class_session' => $section->class?->academicSession?->name ?? $section->class?->session,
                    'branch_id' => $section->branch_id,
                    'teacher_id' => $section->teacher_id,
                    'teacher_name' => $section->teacher?->name,
                    'room_number' => $section->room_number,
                    'capacity' => $section->capacity,
                    'description' => $section->description,
                    'is_active' => $section->is_active,
                    'students_count' => $section->students_count,
                    'active_students_count' => $section->active_students_count,
                ]),
            'classes' => MadrasaClass::query()
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->with('academicSession:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'academic_session_id', 'session', 'is_active', 'branch_id'])
                ->map(fn (MadrasaClass $class) => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'session' => $class->academicSession?->name ?? $class->session,
                    'is_active' => $class->is_active,
                    'branch_id' => $class->branch_id,
                ]),
            'branches' => Branch::query()
                ->when($branchId !== null, fn ($query) => $query->whereKey($branchId))
                ->orderBy('name')->get(['id', 'name']),
            'staffUsers' => DB::table('tenant_user')
                ->join('users', 'users.id', '=', 'tenant_user.user_id')
                ->where('tenant_user.tenant_id', $tenantId)
                ->whereIn('tenant_user.role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
                ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
                ->orderBy('users.name')
                ->get(['users.id', 'users.name']),
            'academicSessions' => AcademicSession::query()
                ->orderByDesc('is_current')->orderByDesc('starts_at')->get(['id', 'name']),
            'filters' => [
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'academic_session_id' => isset($filters['academic_session_id']) ? (string) $filters['academic_session_id'] : '',
                'branch_id' => isset($filters['branch_id']) ? (string) $filters['branch_id'] : '',
            ],
            'canManage' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $validated = $this->validateSection($request);
        $section = StudentSection::create($validated);
        Log::info('academic_section.created', [
            'tenant_id' => $section->tenant_id,
            'actor_id' => $request->user()->id,
            'section_id' => $section->id,
        ]);

        return back()->with('success', 'Section created.');
    }

    public function update(Request $request, StudentSection $section): RedirectResponse
    {
        Gate::authorize('update', $section->class);
        $validated = $this->validateSection($request, $section);
        $section->update($validated);
        Log::info('academic_section.updated', [
            'tenant_id' => $section->tenant_id,
            'actor_id' => $request->user()->id,
            'section_id' => $section->id,
            'changed_fields' => array_keys($section->getChanges()),
        ]);

        return back()->with('success', 'Section updated.');
    }

    public function destroy(StudentSection $section): RedirectResponse
    {
        Gate::authorize('delete', $section->class);
        abort_if(
            $section->students()->exists() || $section->enrollments()->exists() || $section->attendances()->exists(),
            422,
            'This section cannot be deleted while students, enrollment history, or attendance records are assigned.',
        );
        Log::info('academic_section.deleted', [
            'tenant_id' => $section->tenant_id,
            'actor_id' => request()->user()?->id,
            'section_id' => $section->id,
        ]);
        $section->delete();

        return back()->with('success', 'Section deleted.');
    }

    /** @return array<string, mixed> */
    private function validateSection(Request $request, ?StudentSection $section = null): array
    {
        $tenantId = app(TenantContext::class)->current()?->id;
        abort_unless($tenantId !== null, 403);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:60', Rule::unique('student_sections', 'name')
                ->where('tenant_id', $tenantId)
                ->where('class_id', $request->input('class_id'))
                ->ignore($section?->id)],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $section?->class_id))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'teacher_id' => [
                'nullable',
                'integer',
                Rule::exists('tenant_user', 'user_id')->where(fn ($query) => $query
                    ->where('tenant_id', $tenantId)
                    ->whereIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])),
            ],
            'room_number' => ['nullable', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);
        $validator->after(function ($validator) use ($request, $section, $tenantId): void {
            if ($validator->errors()->hasAny(['class_id', 'branch_id', 'teacher_id'])) {
                return;
            }

            $class = MadrasaClass::query()->whereKey($request->input('class_id'))->where('tenant_id', $tenantId)->first();
            if ($class === null) {
                return;
            }

            $branchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;
            if ($class->branch_id !== null && $branchId !== (int) $class->branch_id) {
                $validator->errors()->add('branch_id', 'The section branch must match the class branch.');
            }
            if ($section !== null && (int) $class->id !== (int) $section->class_id
                && ($section->students()->exists() || $section->enrollments()->exists() || $section->attendances()->exists())) {
                $validator->errors()->add(
                    'class_id',
                    'A section cannot be moved to another class after student, enrollment, or attendance records are assigned.',
                );
            }
            if ($request->filled('teacher_id') && $class->branch_id !== null) {
                $teacherBranchId = DB::table('tenant_user')->where('tenant_id', $tenantId)->where('user_id', $request->integer('teacher_id'))->value('branch_id');
                if ($teacherBranchId !== null && (int) $teacherBranchId !== (int) $class->branch_id) {
                    $validator->errors()->add('teacher_id', 'The selected teacher belongs to another branch.');
                }
            }
        });

        return $validator->validate();
    }
}
