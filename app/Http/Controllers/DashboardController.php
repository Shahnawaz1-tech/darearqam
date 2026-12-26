<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, TenantContext $tenantContext): RedirectResponse|Response
    {
        $currentTenant = $tenantContext->current();

        if ($currentTenant === null) {
            $user = $request->user();

            if ($user instanceof User && $user->is_parent_account) {
                return Inertia::render('auth/parent-pending');
            }

            if ($user instanceof User && $user->platformRole() !== null) {
                return to_route('platform.home');
            }

            return Inertia::render('dashboard', [
                'removed' => $user?->tenants()->whereIn('tenants.status', Tenant::GONE)->pluck('tenants.name') ?? [],
                // Open, but its database is not ready yet.
                'preparing' => ($user?->tenants()->wherePivotNull('suspended_at')->get() ?? new Collection)
                    ->filter(fn (Tenant $madrasa): bool => ! in_array($madrasa->status, Tenant::NOT_OPEN, true) && $madrasa->waitsForDatabase())
                    ->pluck('name')->values(),
                'applications' => Tenant::query()->where('applied_by_id', $user?->id)
                    ->whereIn('status', [Tenant::STATUS_PENDING, Tenant::STATUS_REJECTED])
                    ->latest('id')->limit(5)->get()
                    ->map(fn (Tenant $madrasa): array => [
                        'id' => $madrasa->id, 'name' => $madrasa->name,
                        'status' => $madrasa->status, 'reason' => $madrasa->status_reason,
                    ]),
            ]);
        }

        $route = match ($currentTenant->pivot->role) {
            Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN => 'admin.dashboard',
            Tenant::ROLE_ACCOUNTANT => 'admin.fees.index',
            Tenant::ROLE_MEMBER, Tenant::ROLE_STAFF => 'staff.dashboard',
            Tenant::ROLE_COMPUTER_OPERATOR => 'operator.syllabus.index',
            Tenant::ROLE_STUDENT => 'student.dashboard',
            Tenant::ROLE_PARENT => 'parent.dashboard',
            default => abort(403),
        };

        return to_route($route);
    }
}
