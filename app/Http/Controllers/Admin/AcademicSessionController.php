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
            ->get();

        return Inertia::render('admin/academic-sessions', [
            'sessions' => $sessions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', AcademicSession::class);
        $tenantId = app(TenantContext::class)->current()?->getKey();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'max:30', Rule::unique('academic_sessions', 'code')->where('tenant_id', $tenantId)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['required', 'boolean'],
            'is_current' => ['required', 'boolean'],
        ]);
        $this->ensureCurrentSessionIsActive($validated);

        DB::transaction(function () use ($validated): void {
            $this->lockTenantSessionSlot();
            if ($validated['is_current']) {
                AcademicSession::query()->update(['is_current' => false]);
            }
            AcademicSession::create($validated);
        });

        return back()->with('success', 'Academic session created.');
    }

    public function update(Request $request, AcademicSession $session): RedirectResponse
    {
        Gate::authorize('update', $session);
        $tenantId = app(TenantContext::class)->current()?->getKey();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'max:30', Rule::unique('academic_sessions', 'code')->where('tenant_id', $tenantId)->ignore($session->id)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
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

        return back()->with('success', 'Academic session updated.');
    }

    public function destroy(AcademicSession $session): RedirectResponse
    {
        Gate::authorize('delete', $session);
        abort_if(
            $session->classes()->exists()
                || $session->enrollments()->exists()
                || Student::query()->where('academic_session_id', $session->id)->exists()
                || DB::table('class_academic_session')->where('academic_session_id', $session->id)->exists(),
            422,
            'This academic session cannot be deleted because students, classes, or enrollment history are assigned to it.',
        );
        $session->delete();

        return back()->with('success', 'Academic session deleted.');
    }

    public function options(Request $request): array
    {
        Gate::authorize('viewAny', AcademicSession::class);

        return AcademicSession::active()
            ->orderByDesc('is_current')
            ->orderByDesc('starts_at')
            ->get(['id', 'name', 'code', 'is_current'])
            ->toArray();
    }

    /** @param array<string, mixed> $validated */
    private function ensureCurrentSessionIsActive(array $validated): void
    {
        if ($validated['is_current'] && ! $validated['is_active']) {
            throw ValidationException::withMessages([
                'is_current' => 'The current academic session must be active.',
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
