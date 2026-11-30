<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;

class StaffPolicy
{
    /**
     * Determine if the user can view any staff members.
     */
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    /**
     * Determine if the user can view the staff member.
     */
    public function view(User $user, User $staff): bool
    {
        if (! $this->belongsToCurrentTenant($staff)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        if ($user->isBranchAdmin()) {
            return $this->isSameBranch($user, $staff);
        }

        return false;
    }

    /**
     * Determine if the user can create staff members.
     */
    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can update the staff member.
     */
    public function update(User $user, User $staff): bool
    {
        if (! $this->belongsToCurrentTenant($staff)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can delete the staff member.
     */
    public function delete(User $user, User $staff): bool
    {
        if (! $this->belongsToCurrentTenant($staff)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can assign classes to staff.
     */
    public function assignClasses(User $user, User $staff): bool
    {
        if (! $this->belongsToCurrentTenant($staff)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Check if the staff member belongs to the current tenant.
     */
    private function belongsToCurrentTenant(User $staff): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null
            && $staff->tenants()
                ->whereKey($tenant->getKey())
                ->exists();
    }

    /**
     * Check if two users are in the same branch.
     */
    private function isSameBranch(User $user, User $staff): bool
    {
        if ($user->branch_id === null || $staff->branch_id === null) {
            return false;
        }

        return (int) $user->branch_id === (int) $staff->branch_id;
    }
}