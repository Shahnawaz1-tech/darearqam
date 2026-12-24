<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\Branch;
use App\Models\FeeStructure;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\Tenant;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClassController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $tenantId = app(TenantContext::class)->current()?->getKey();
        $academicSessions = AcademicSession::query()
            ->orderByDesc('is_current')
            ->orderByDesc('starts_at')
            ->get(['id', 'name', 'code', 'is_current', 'is_active']);

        $branchId = app(StudentAccess::class)->branchLimit(request()->user());
        $classes = MadrasaClass::with(['academicSession', 'department'])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->withCount([
                'enrollments as students_count' => fn ($query) => $query
                    ->active()
                    ->whereHas('student', fn ($studentQuery) => $studentQuery->active()),
                'sections',
                'subjects',
            ])
            ->latest()
            ->get()
            ->map(function (MadrasaClass $class) use ($tenantId, $academicSessions): array {
                $academicSession = $class->academicSession
                    ?? $academicSessions->first(fn (AcademicSession $session) => $session->code === $class->session)
                    ?? $academicSessions->first(fn (AcademicSession $session) => $session->name === $class->session);

                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'code' => $class->code,
                    'description' => $class->description,
                    'capacity' => $class->capacity,
                    'type' => $class->type,
                    'department_id' => $class->department_id,
                    'department_name' => $class->department?->name,
                    'branch_id' => $class->branch_id,
                    'session' => $academicSession?->name ?? $class->session,
                    'academic_session_id' => $academicSession?->id,
                    'subject_ids' => $class->assignedSubjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->values(),
                    'teacher_ids' => DB::table('teacher_class')
                        ->where('tenant_id', $tenantId)
                        ->where('class_id', $class->id)
                        ->distinct()
                        ->pluck('user_id')
                        ->map(fn ($id) => (int) $id)
                        ->values(),
                    'is_active' => $class->is_active,
                    'student_count' => $class->students_count,
                    'sections_count' => $class->sections_count,
                    'subjects_count' => $class->subjects_count,
                ];
            });

        return Inertia::render('admin/classes', [
            'classes' => $classes,
            'academicSessions' => $academicSessions,
            'departments' => AdmissionDepartment::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'name_ur', 'is_active']),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name', 'code', 'class_id', 'is_active']),
            'staffUsers' => DB::table('tenant_user')
                ->join('users', 'users.id', '=', 'tenant_user.user_id')
                ->where('tenant_user.tenant_id', $tenantId)
                ->whereIn('tenant_user.role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
                ->orderBy('users.name')
                ->get(['users.id', 'users.name']),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $tenantId = app(TenantContext::class)->current()?->getKey();

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('classes', 'name')
                    ->where('tenant_id', $tenantId)
                    ->where('academic_session_id', $request->input('academic_session_id'))
                    ->where('branch_id', $request->input('branch_id')),
            ],
            'code' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('classes', 'code')
                    ->where('tenant_id', $tenantId)
                    ->where('academic_session_id', $request->input('academic_session_id')),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'type' => ['required', 'in:hifz,nazra,dars_e_nizami,tajweed,arabic,modern,general'],
            'department_id' => [
                'required',
                'integer',
                Rule::exists('admission_departments', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', true),
            ],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'session' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId)],
            'teacher_ids' => ['array'],
            'teacher_ids.*' => ['integer', 'distinct', Rule::exists('tenant_user', 'user_id')->where(fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->whereIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]))],
        ]);
        [$academicSessionId, $session] = $this->resolveAcademicSession((int) $validated['academic_session_id']);

        $class = DB::transaction(function () use ($tenantId, $validated, $academicSessionId, $session): MadrasaClass {
            $class = MadrasaClass::create([
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'description' => $validated['description'] ?? null,
                'capacity' => $validated['capacity'] ?? null,
                'type' => $validated['type'],
                'department_id' => $validated['department_id'],
                'branch_id' => $validated['branch_id'] ?? null,
                'session' => $session,
                'academic_session_id' => $academicSessionId,
                'is_active' => $validated['is_active'] ?? true,
            ]);
            $this->syncAcademicSession($tenantId, $class, $academicSessionId);
            $this->syncAssignments($tenantId, $class, $validated);

            return $class;
        });
        Log::info('academic_class.created', [
            'tenant_id' => $tenantId,
            'actor_id' => $request->user()->id,
            'class_id' => $class->id,
        ]);

        return back()->with('success', __('Class created.'));
    }

    public function update(Request $request, MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('update', $class);
        $tenantId = app(TenantContext::class)->current()?->getKey();

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('classes', 'name')
                    ->where('tenant_id', $tenantId)
                    ->where('academic_session_id', $request->input('academic_session_id'))
                    ->where('branch_id', $request->input('branch_id'))
                    ->ignore($class->id),
            ],
            'code' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('classes', 'code')
                    ->where('tenant_id', $tenantId)
                    ->where('academic_session_id', $request->input('academic_session_id'))
                    ->ignore($class->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'type' => ['required', 'in:hifz,nazra,dars_e_nizami,tajweed,arabic,modern,general'],
            'department_id' => [
                'required',
                'integer',
                Rule::exists('admission_departments', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $class->department_id)),
            ],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'academic_session_id' => [
                'required',
                'integer',
                Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $class->academic_session_id)),
            ],
            'session' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId)],
            'teacher_ids' => ['array'],
            'teacher_ids.*' => ['integer', 'distinct', Rule::exists('tenant_user', 'user_id')->where(fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->whereIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]))],
        ]);
        $currentSession = $class->academicSession;
        [$academicSessionId, $session] = $this->resolveAcademicSession(
            (int) $validated['academic_session_id'],
            $currentSession?->id,
        );

        if ($academicSessionId !== $currentSession?->id && $this->hasHistoricalRecords($class)) {
            throw ValidationException::withMessages([
                'academic_session_id' => __('A class session cannot be changed after students, enrollment, attendance, exam, or application records are assigned.'),
            ]);
        }

        DB::transaction(function () use ($tenantId, $class, $validated, $academicSessionId, $session, $currentSession): void {
            $class->update([
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'description' => $validated['description'] ?? null,
                'capacity' => $validated['capacity'] ?? null,
                'branch_id' => $validated['branch_id'] ?? null,
                'type' => $validated['type'],
                'department_id' => $validated['department_id'],
                'session' => $session,
                'academic_session_id' => $academicSessionId,
                'is_active' => $validated['is_active'] ?? $class->is_active,
            ]);
            $this->syncAcademicSession($tenantId, $class, $academicSessionId, $currentSession?->id);
            $this->syncAssignments($tenantId, $class, $validated);
        });
        Log::info('academic_class.updated', [
            'tenant_id' => $tenantId,
            'actor_id' => $request->user()->id,
            'class_id' => $class->id,
            'changed_fields' => array_keys($class->getChanges()),
        ]);

        return back()->with('success', __('Class updated.'));
    }

    public function destroy(MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('delete', $class);
        abort_if(
            $class->students()->exists()
                || $class->enrollments()->exists()
                || AdmissionApplication::query()->where('class_id', $class->id)->exists()
                || FeeStructure::query()->where('class_id', $class->id)->exists()
                || $class->sections()->exists()
                || $class->subjects()->exists()
                || $class->assignedSubjects()->exists()
                || $class->exams()->exists()
                || $class->attendances()->exists(),
            422,
            'This class cannot be deleted while students, applications, or enrollment history are assigned.',
        );

        Log::info('academic_class.deleted', [
            'tenant_id' => $class->tenant_id,
            'actor_id' => request()->user()?->id,
            'class_id' => $class->id,
        ]);
        $class->delete();

        return back()->with('success', __('Class deleted.'));
    }

    public function bySession(AcademicSession $session): array
    {
        Gate::authorize('viewAny', MadrasaClass::class);

        abort_unless((int) $session->tenant_id === (int) app(TenantContext::class)->current()?->getKey(), 404);

        return MadrasaClass::query()
            ->where(function ($query) use ($session): void {
                $query->where('academic_session_id', $session->id)
                    ->orWhere('session', $session->name)
                    ->orWhere('session', $session->code);
            })
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->toArray();
    }

    public function subjects(MadrasaClass $class): array
    {
        Gate::authorize('view', $class);

        return $class->assignedSubjects()
            ->active()
            ->orderBy('subjects.name')
            ->get(['subjects.id', 'subjects.name', 'subjects.code'])
            ->toArray();
    }

    /** @param array<string, mixed> $validated */
    private function syncAssignments(?int $tenantId, MadrasaClass $class, array $validated): void
    {
        if ($tenantId === null) {
            abort(403);
        }

        if (array_key_exists('subject_ids', $validated)) {
            $subjectIds = array_map('intval', $validated['subject_ids']);
            DB::table('class_subject')->where('tenant_id', $tenantId)->where('class_id', $class->id)->delete();
            foreach (array_values(array_unique($subjectIds)) as $subjectId) {
                DB::table('class_subject')->insert([
                    'tenant_id' => $tenantId,
                    'class_id' => $class->id,
                    'subject_id' => $subjectId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (array_key_exists('teacher_ids', $validated)) {
            DB::table('teacher_class')
                ->where('tenant_id', $tenantId)
                ->where('class_id', $class->id)
                ->delete();

            foreach (array_values(array_unique(array_map('intval', $validated['teacher_ids']))) as $teacherId) {
                DB::table('teacher_class')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $teacherId,
                    'class_id' => $class->id,
                    'course_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function syncAcademicSession(?int $tenantId, MadrasaClass $class, ?int $sessionId, ?int $previousSessionId = null): void
    {
        if ($tenantId === null) {
            abort(403);
        }

        if ($previousSessionId !== null && $previousSessionId !== $sessionId) {
            DB::table('class_academic_session')
                ->where('tenant_id', $tenantId)
                ->where('class_id', $class->id)
                ->where('academic_session_id', $previousSessionId)
                ->delete();
        }

        if ($sessionId !== null) {
            DB::table('class_academic_session')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'class_id' => $class->id,
                'academic_session_id' => $sessionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @return array{0: int|null, 1: string}
     */
    private function resolveAcademicSession(int $academicSessionId, ?int $existingSessionId = null): array
    {
        $academicSession = AcademicSession::query()->findOrFail($academicSessionId);
        abort_if(
            ! $academicSession->is_active && $academicSession->id !== $existingSessionId,
            422,
            'Only active academic sessions can be assigned to a class.',
        );

        return [$academicSession->id, $academicSession->name];
    }

    private function hasHistoricalRecords(MadrasaClass $class): bool
    {
        return $class->students()->exists()
            || $class->enrollments()->exists()
            || $class->exams()->exists()
            || $class->attendances()->exists()
            || AdmissionApplication::query()->where('class_id', $class->id)->exists();
    }
}
