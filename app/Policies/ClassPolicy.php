<?php

namespace App\Policies;

use App\Models\MadrasaClass;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;

class ClassPolicy
{
    /**
     * Determine if the user can view any classes.
     */
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    /**
     * Determine if the user can view the class.
     */
    public function view(User $user, MadrasaClass $class): bool
    {
        if (! $this->belongsToCurrentTenant($class)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        if ($user->isBranchAdmin()) {
            return $this->canAccessClass($user, $class);
        }

        return false;
    }

    /**
     * Determine if the user can create classes.
     */
    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can update the class.
     */
    public function update(User $user, MadrasaClass $class): bool
    {
        if (! $this->belongsToCurrentTenant($class)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can delete the class.
     */
    public function delete(User $user, MadrasaClass $class): bool
    {
        if (! $this->belongsToCurrentTenant($class)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Check if the class belongs to the current tenant.
     */
    private function belongsToCurrentTenant(MadrasaClass $class): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $class->tenant_id === (int) $tenant->getKey();
    }

    /** A class with no branch is for the owner and admins only. */
    private function canAccessClass(User $user, MadrasaClass $class): bool
    {
        $branchId = app(StudentAccess::class)->authorizedBranchId($user);

        return $branchId !== null && (int) $class->branch_id === $branchId;
    }
}
