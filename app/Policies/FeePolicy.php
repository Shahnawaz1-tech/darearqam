<?php

namespace App\Policies;

use App\Models\Fee;
use App\Models\Student;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

class FeePolicy
{
    /**
     * Determine if the user can view any fees.
     */
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() 
            || $user->isBranchAdmin() 
            || $user->isTenantAccountant();
    }

    /**
     * Determine if the user can view the fee.
     */
    public function view(User $user, Fee $fee): bool
    {
        if (! $this->belongsToCurrentTenant($fee)) {
            return false;
        }

        // Delegate to StudentPolicy's manageFees method
        return Gate::forUser($user)->allows('manageFees', $fee->student);
    }

    /**
     * Determine if the user can create fees.
     */
    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin() 
            || $user->isBranchAdmin() 
            || $user->isTenantAccountant();
    }

    /**
     * Determine if the user can update the fee.
     */
    public function update(User $user, Fee $fee): bool
    {
        return $this->view($user, $fee);
    }

    /**
     * Determine if the user can delete the fee.
     * Fees cannot be deleted as per business rules.
     */
    public function delete(User $user, Fee $fee): bool
    {
        return false;
    }

    /**
     * Determine if the user can record payment for the fee.
     */
    public function recordPayment(User $user, Fee $fee): bool
    {
        return $this->view($user, $fee);
    }

    /**
     * Determine if the user can reverse payment for the fee.
     */
    public function reversePayment(User $user, Fee $fee): bool
    {
        return $this->view($user, $fee);
    }

    /**
     * Determine if the user can apply discount to the fee.
     */
    public function applyDiscount(User $user, Fee $fee): bool
    {
        return $this->view($user, $fee);
    }

    /**
     * Check if the fee belongs to the current tenant.
     */
    private function belongsToCurrentTenant(Fee $fee): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $fee->tenant_id === (int) $tenant->getKey();
    }
}