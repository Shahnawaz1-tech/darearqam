<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    public function __construct(private TenantContext $tenantContext) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            // Clear a prior request's tenant when running in a long-lived worker.
            $this->tenantContext->initialize(new Collection, null);

            return $next($request);
        }

        // Not approved or ready yet, turned down, deleted, or this person's access was stopped: as if not a member.
        $tenants = $user->tenants()->wherePivotNull('suspended_at')->get()
            ->filter(fn (Tenant $tenant): bool => ! in_array($tenant->status, Tenant::NOT_OPEN, true) && ! $tenant->waitsForDatabase())
            ->values();

        // At a madrasa's own address there is only that madrasa, whatever else this
        // person belongs to and whatever they chose before.
        if ($here = MadrasaHost::current()) {
            $tenants = $tenants->filter(fn (Tenant $tenant): bool => $tenant->is($here))->values();
            $this->tenantContext->initialize($tenants, $tenants->first());

            return $next($request);
        }

        $selectedTenantId = $request->session()->get('current_tenant_id');

        $currentTenant = $selectedTenantId
            ? $tenants->firstWhere('id', (int) $selectedTenantId)
            : null;

        if ($currentTenant === null) {
            // A suspended madrasa is chosen only when there is no other.
            $currentTenant = $tenants->first(fn (Tenant $tenant): bool => $tenant->status !== Tenant::STATUS_SUSPENDED)
                ?? $tenants->first();
        }

        if ($currentTenant instanceof Tenant) {
            $request->session()->put('current_tenant_id', $currentTenant->id);
        } else {
            $request->session()->forget('current_tenant_id');
        }

        $this->tenantContext->initialize($tenants, $currentTenant);

        return $next($request);
    }
}
