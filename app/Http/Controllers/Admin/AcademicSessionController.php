<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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

        DB::transaction(function () use ($validated): void {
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

        DB::transaction(function () use ($session, $validated): void {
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
            $session->classes()->exists() || $session->enrollments()->exists(),
            422,
            'This academic session cannot be deleted because it has classes or enrollment history.',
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
}
