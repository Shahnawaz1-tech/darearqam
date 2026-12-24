<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AcademicSessionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AcademicSession::class);

        $sessions = AcademicSession::query()
            ->withCount(['classes', 'enrollments'])
            ->orderByDesc('is_current')
            ->orderByDesc('starts_at')
            ->get()
            ->map(function (AcademicSession $session): AcademicSession {
                $session->setAttribute('operational_status', $session->operationalStatus());

                return $session;
            });

        $currentSession = $sessions->firstWhere('is_current', true);

        return Inertia::render('admin/academic-sessions', [
            'sessions' => $sessions,
            'overview' => [
                'current_session' => $currentSession?->name,
                'active_sessions' => $sessions->where('is_active', true)->count(),
                'classes' => $currentSession?->classes()->active()->count() ?? 0,
                'sections' => $currentSession?->classes()->withCount('sections')->get()->sum('sections_count') ?? 0,
                'subjects' => $currentSession?->classes()->withCount('subjects')->get()->sum('subjects_count') ?? 0,
                'active_students' => $currentSession?->students()->where('status', 'active')->count() ?? 0,
                'classes_without_sections' => $currentSession?->classes()
                    ->whereDoesntHave('sections', fn ($query) => $query->where('is_active', true))
                    ->count() ?? 0,
                'classes_without_subjects' => $currentSession?->classes()
                    ->whereDoesntHave('subjects', fn ($query) => $query->where('is_active', true))
                    ->count() ?? 0,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', AcademicSession::class);
        $tenantId = app(TenantContext::class)->current()?->getKey();
        $request->merge([
            'code' => $request->filled('code') ? $request->input('code') : $request->input('name'),
            'hijri_label' => $request->filled('hijri_label') ? $request->input('hijri_label') : $request->input('name'),
            'is_current' => $request->has('is_current')
                ? $request->boolean('is_current')
                : $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:30', Rule::unique('academic_sessions', 'name')->where('tenant_id', $tenantId)],
            'code' => ['required', 'string', 'max:30', Rule::unique('academic_sessions', 'code')->where('tenant_id', $tenantId)],
            'hijri_label' => ['nullable', 'string', 'max:30'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'admissions_open_at' => ['nullable', 'date'],
            'admissions_close_at' => ['nullable', 'date', 'after_or_equal:admissions_open_at'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'is_current' => ['required', 'boolean'],
        ]);
        $this->ensureCurrentSessionIsActive($validated);

        $session = DB::transaction(function () use ($validated): AcademicSession {
            $this->lockTenantSessionSlot();
            if ($validated['is_current']) {
                AcademicSession::query()->update(['is_current' => false]);
            }

            return AcademicSession::create($validated);
        });
        Log::info('academic_session.created', [
            'tenant_id' => $tenantId,
            'actor_id' => $request->user()->id,
            'academic_session_id' => $session->id,
        ]);

        return back()->with('success', __('Academic session created.'));
    }

    public function update(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $tenantId = app(TenantContext::class)->current()?->getKey();
        $request->merge([
            'code' => $request->filled('code') ? $request->input('code') : $request->input('name'),
            'hijri_label' => $request->filled('hijri_label') ? $request->input('hijri_label') : $request->input('name'),
            'is_current' => $request->has('is_current')
                ? $request->boolean('is_current')
                : $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:30', Rule::unique('academic_sessions', 'name')->where('tenant_id', $tenantId)->ignore($session->id)],
            'code' => ['required', 'string', 'max:30', Rule::unique('academic_sessions', 'code')->where('tenant_id', $tenantId)->ignore($session->id)],
            'hijri_label' => ['nullable', 'string', 'max:30'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'admissions_open_at' => ['nullable', 'date'],
            'admissions_close_at' => ['nullable', 'date', 'after_or_equal:admissions_open_at'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'is_current' => ['required', 'boolean'],
        ]);
        $this->ensureCurrentSessionIsActive($validated);

        DB::transaction(function () use ($session, $validated): void {
            $this->lockTenantSessionSlot();
            if ($validated['is_current']) {
                AcademicSession::query()->where('id', '!=', $session->id)->update(['is_current' => false]);
            }
            $session->update($validated);
        });
        Log::info('academic_session.updated', [
            'tenant_id' => $tenantId,
            'actor_id' => $request->user()->id,
            'academic_session_id' => $session->id,
            'changed_fields' => array_keys($session->getChanges()),
        ]);

        return back()->with('success', __('Academic session updated.'));
    }

    public function destroy(AcademicSession $session): RedirectResponse
    {
        Gate::authorize('delete', $session);
        abort_if(
            $session->classes()->exists()
                || $session->enrollments()->exists()
                || Student::query()->where('academic_session_id', $session->id)->exists()
                || DB::table('class_academic_session')->where('academic_session_id', $session->id)->exists()
                || (Schema::hasTable('admission_applications')
                    && Schema::hasColumn('admission_applications', 'academic_session_id')
                    && DB::table('admission_applications')->where('academic_session_id', $session->id)->exists())
                || (Schema::hasTable('student_roll_sequences')
                    && Schema::hasColumn('student_roll_sequences', 'academic_session_id')
                    && DB::table('student_roll_sequences')->where('academic_session_id', $session->id)->exists()),
            422,
            'This academic session cannot be deleted because students, classes, or enrollment history are assigned to it.',
        );
        Log::info('academic_session.deleted', [
            'tenant_id' => $session->tenant_id,
            'actor_id' => request()->user()?->id,
            'academic_session_id' => $session->id,
        ]);
        $session->delete();

        return back()->with('success', __('Academic session deleted.'));
    }

    public function options(Request $request): array
    {
        Gate::authorize('viewAny', AcademicSession::class);

        return AcademicSession::active()
            ->orderByDesc('is_current')
            ->orderByDesc('starts_at')
            ->get(['id', 'name', 'code', 'is_current', 'starts_at', 'ends_at'])
            ->toArray();
    }

    /** @param array<string, mixed> $validated */
    private function ensureCurrentSessionIsActive(array $validated): void
    {
        if ($validated['is_current'] && ! $validated['is_active']) {
            throw ValidationException::withMessages([
                'is_current' => __('The current academic session must be active.'),
            ]);
        }
    }

    private function lockTenantSessionSlot(): void
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();
        abort_unless($tenantId !== null, 403);

        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }
}
