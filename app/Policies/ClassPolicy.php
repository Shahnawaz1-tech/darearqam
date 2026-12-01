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

    /**
     * Check if the user has an authorized branch.
     */
    private function hasAuthorizedBranch(User $user): bool
    {
        return app(StudentAccess::class)->authorizedBranchId($user) !== null;
    }

    /**
     * Check if the user can access the class (branch-level check).
     */
    private function canAccessClass(User $user, MadrasaClass $class): bool
    {
        if (! $this->hasAuthorizedBranch($user)) {
            return false;
        }

        $branchId = app(StudentAccess::class)->authorizedBranchId($user);

        // If class has no branch_id, it's accessible to all branch admins in the tenant
        if ($class->branch_id === null) {
            return true;
        }

        return (int) $class->branch_id === $branchId;
    }
}