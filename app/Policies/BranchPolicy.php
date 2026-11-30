<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use App\Tenancy\TenantContext;

class BranchPolicy
{
    /**
     * Determine if the user can view any branches.
     */
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    /**
     * Determine if the user can view the branch.
     */
    public function view(User $user, Branch $branch): bool
    {
        if (! $this->belongsToCurrentTenant($branch)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        // Branch admin can view their own branch
        if ($user->isBranchAdmin()) {
            return $user->branch_id !== null 
                && (int) $user->branch_id === (int) $branch->id;
        }

        return false;
    }

    /**
     * Determine if the user can create branches.
     */
    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can update the branch.
     */
    public function update(User $user, Branch $branch): bool
    {
        if (! $this->belongsToCurrentTenant($branch)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can delete the branch.
     */
    public function delete(User $user, Branch $branch): bool
    {
        if (! $this->belongsToCurrentTenant($branch)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Check if the branch belongs to the current tenant.
     */
    private function belongsToCurrentTenant(Branch $branch): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $branch->tenant_id === (int) $tenant->getKey();
    }
}