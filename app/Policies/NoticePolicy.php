<?php

namespace App\Policies;

use App\Models\Notice;
use App\Models\User;
use App\Tenancy\TenantContext;

class NoticePolicy
{
    /**
     * Determine if the user can view any notices.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated tenant members can view notices
        $tenant = app(TenantContext::class)->current();
        
        return $tenant !== null
            && $user->tenants()->whereKey($tenant->getKey())->exists();
    }

    /**
     * Determine if the user can view the notice.
     */
    public function view(User $user, Notice $notice): bool
    {
        if (! $this->belongsToCurrentTenant($notice)) {
            return false;
        }

        // All tenant members can view notices
        $tenant = app(TenantContext::class)->current();
        
        return $tenant !== null
            && $user->tenants()->whereKey($tenant->getKey())->exists();
    }

    /**
     * Determine if the user can create notices.
     */
    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    /**
     * Determine if the user can update the notice.
     */
    public function update(User $user, Notice $notice): bool
    {
        if (! $this->belongsToCurrentTenant($notice)) {
            return false;
        }

        // Madrasa admins can update any notice, or creator can update their own
        return $user->isMadrasaAdmin() 
            || (int) $notice->created_by === (int) $user->id;
    }

    /**
     * Determine if the user can delete the notice.
     */
    public function delete(User $user, Notice $notice): bool
    {
        if (! $this->belongsToCurrentTenant($notice)) {
            return false;
        }

        // Madrasa admins can delete any notice, or creator can delete their own
        return $user->isMadrasaAdmin() 
            || (int) $notice->created_by === (int) $user->id;
    }

    /**
     * Check if the notice belongs to the current tenant.
     */
    private function belongsToCurrentTenant(Notice $notice): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $notice->tenant_id === (int) $tenant->getKey();
    }
}