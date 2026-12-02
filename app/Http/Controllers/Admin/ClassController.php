<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClassController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $tenantId = app(TenantContext::class)->current()?->getKey();

        $classes = MadrasaClass::withCount([
            'enrollments as students_count' => fn ($query) => $query
                ->active()
                ->whereHas('student', fn ($studentQuery) => $studentQuery->active()),
        ])
            ->latest()
            ->get()
            ->map(fn (MadrasaClass $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type,
                'session' => $c->session,
                'academic_session_id' => $c->academic_session_id,
                'subject_ids' => $c->assignedSubjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->values(),
                'teacher_ids' => DB::table('teacher_class')
                    ->where('tenant_id', $tenantId)
                    ->where('class_id', $c->id)
                    ->distinct()
                    ->pluck('user_id')
                    ->map(fn ($id) => (int) $id)
                    ->values(),
                'is_active' => $c->is_active,
                'student_count' => $c->students_count,
            ]);

        return Inertia::render('admin/classes', [
            'classes' => $classes,
            'academicSessions' => AcademicSession::active()->orderByDesc('is_current')->orderByDesc('starts_at')->get(['id', 'name', 'code', 'is_current']),
            'subjects' => Subject::active()->orderBy('name')->get(['id', 'name', 'code', 'class_id']),
            'staffUsers' => DB::table('tenant_user')
                ->join('users', 'users.id', '=', 'tenant_user.user_id')
                ->where('tenant_user.tenant_id', $tenantId)
                ->whereIn('tenant_user.role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
                ->orderBy('users.name')
                ->get(['users.id', 'users.name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $tenantId = app(TenantContext::class)->current()?->getKey();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'in:hifz,nazra,dars_e_nizami,tajweed,arabic,modern,general'],
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
            'session' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId)],
            'teacher_ids' => ['array'],
            'teacher_ids.*' => ['integer', 'distinct', Rule::exists('tenant_user', 'user_id')->where(fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->whereIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]))],
        ]);
        $session = ($validated['academic_session_id'] ?? null)
            ? AcademicSession::findOrFail($validated['academic_session_id'])->name
            : ($validated['session'] ?? '');
        abort_if($session === '', 422, 'An academic session is required.');

        $class = null;
        DB::transaction(function () use (&$class, $tenantId, $validated, $session): void {
            $class = MadrasaClass::create([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'session' => $session,
                'academic_session_id' => $validated['academic_session_id'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);
            $this->syncAssignments($tenantId, $class, $validated);
        });

        return back()->with('success', 'Class created.');
    }

    public function update(Request $request, MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('update', $class);
        $tenantId = app(TenantContext::class)->current()?->getKey();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'in:hifz,nazra,dars_e_nizami,tajweed,arabic,modern,general'],
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
            'session' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId)],
            'teacher_ids' => ['array'],
            'teacher_ids.*' => ['integer', 'distinct', Rule::exists('tenant_user', 'user_id')->where(fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->whereIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]))],
        ]);
        $session = ($validated['academic_session_id'] ?? null)
            ? AcademicSession::findOrFail($validated['academic_session_id'])->name
            : ($validated['session'] ?? $class->session);

        DB::transaction(function () use ($tenantId, $class, $validated, $session): void {
            $class->update([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'session' => $session,
                'academic_session_id' => $validated['academic_session_id'] ?? null,
                'is_active' => $validated['is_active'] ?? $class->is_active,
            ]);
            $this->syncAssignments($tenantId, $class, $validated);
        });

        return back()->with('success', 'Class updated.');
    }

    public function destroy(MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('delete', $class);
        abort_if($class->students()->exists() || $class->enrollments()->exists(), 422, 'This class cannot be deleted while students or enrollment history are assigned.');

        $class->delete();

        return back()->with('success', 'Class deleted.');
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

        $subjectIds = array_map('intval', $validated['subject_ids'] ?? []);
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

        DB::table('teacher_class')
            ->where('tenant_id', $tenantId)
            ->where('class_id', $class->id)
            ->delete();

        foreach (array_values(array_unique(array_map('intval', $validated['teacher_ids'] ?? []))) as $teacherId) {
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
