<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;

class TenantPolicy
{
    /**
     * Determine if the user can update tenant settings.
     */
    public function update(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }
}