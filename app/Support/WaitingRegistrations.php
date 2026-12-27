<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * The people who registered with the open madrasa, as far as this person may
 * answer them. The approvals page and the number in the menu both read it, so
 * the menu never promises more than the page shows.
 */
class WaitingRegistrations
{
    private const TEACHERS = [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER];

    /** Everyone who works in a madrasa. A teacher does not decide about them. */
    private const COLLEAGUES = [
        Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT, ...self::TEACHERS,
    ];

    public function __construct(private readonly TenantContext $context) {}

    /** @return Builder<User> */
    public function for(User $reviewer, Tenant $tenant): Builder
    {
        $registrations = User::query()->where('registration_tenant_id', $tenant->id);
        if (! $reviewer->tenants()->whereKey($tenant->id)->wherePivotIn('role', self::TEACHERS)->exists()) {
            return $registrations;
        }

        return $registrations->whereIn('registration_role', [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT])
            ->whereDoesntHave('tenants', fn ($members) => $members->where('tenants.id', $tenant->id)
                ->whereIn('tenant_user.role', self::COLLEAGUES));
    }

    /** How many wait for this person's answer. Nobody does for those who may not give one. */
    public function count(?User $reviewer): int
    {
        $tenant = $this->context->current();
        if ($reviewer === null || $tenant === null || Gate::forUser($reviewer)->denies('review-registrations')) {
            return 0;
        }

        return $this->for($reviewer, $tenant)->where('registration_status', 'pending')->count();
    }
}
