<?php

namespace App\Policies;

use App\Models\AdmissionDepartment;
use App\Models\User;
use App\Tenancy\TenantContext;

/** Departments belong to the whole madrasa: a branch admin may read them. */
class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    public function update(User $user, AdmissionDepartment $department): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $user->isMadrasaAdmin() && $tenant !== null && $department->tenant_id === (int) $tenant->getKey();
    }

    public function delete(User $user, AdmissionDepartment $department): bool
    {
        return $this->update($user, $department);
    }
}
