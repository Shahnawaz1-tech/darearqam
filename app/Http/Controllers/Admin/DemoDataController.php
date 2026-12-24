<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DemoDataService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Models\Tenant;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DemoDataController extends Controller
{
    public function __construct(
        private readonly DemoDataService $service,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(): Response
    {
        Gate::authorize('update', Tenant::class);

        return Inertia::render('admin/settings/demo-data', [
            'status' => $this->service->status(),
            'isDemoAllowed' => ! app()->isProduction() || config('madrasa.allow_demo_on_production', false),
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $this->requireOwner();

        if (app()->isProduction() && ! config('madrasa.allow_demo_on_production', false)) {
            return back()->withErrors(['demo' => __('Demo data generation is disabled in production. Set ALLOW_DEMO_ON_PRODUCTION=true to enable.')]);
        }

        try {
            $this->service->generate($request->user());
        } catch (Throwable $e) {
            return back()->withErrors(['demo' => $e->getMessage()]);
        }

        return back()->with('success', __('Demo data generated successfully.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $this->requireOwner();

        $request->validate([
            'confirmation' => ['required', 'in:DELETE'],
        ]);

        try {
            $this->service->remove($request->user());
        } catch (Throwable $e) {
            return back()->withErrors(['demo' => $e->getMessage()]);
        }

        return back()->with('success', __('All demo data has been permanently removed.'));
    }

    public function status(): JsonResponse
    {
        Gate::authorize('update', Tenant::class);

        return response()->json($this->service->status());
    }

    private function requireOwner(): void
    {
        $role = $this->tenantContext->current()?->pivot?->role;
        abort_unless($role === Tenant::ROLE_OWNER, 403, __('Only the workspace owner can manage demo data.'));
    }
}
