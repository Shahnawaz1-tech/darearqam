<?php

namespace App\Policies;

use App\Models\AcademicSession;
use App\Models\User;
use App\Tenancy\TenantContext;

class AcademicSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    public function view(User $user, AcademicSession $session): bool
    {
        return $this->update($user, $session);
    }

    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    public function update(User $user, AcademicSession $session): bool
    {
        return $user->isMadrasaAdmin() && $this->belongsToCurrentTenant($session);
    }

    public function delete(User $user, AcademicSession $session): bool
    {
        return $this->update($user, $session);
    }

    private function belongsToCurrentTenant(AcademicSession $session): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $session->tenant_id === (int) $tenant->getKey();
    }
}
