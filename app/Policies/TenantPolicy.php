<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function platformOwner(User $user): bool
    {
        return $user->isPlatformAdmin();
    }

    /**
     * Determine if the user can update tenant settings.
     */
    public function update(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }
}
