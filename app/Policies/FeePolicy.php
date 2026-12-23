<?php

namespace App\Policies;

use App\Models\StudentFeeInvoice;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

/** Fee bills. Who may reach a student's money is decided in StudentPolicy. */
class FeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin()
            || $user->isBranchAdmin()
            || $user->isTenantAccountant();
    }

    public function view(User $user, StudentFeeInvoice $bill): bool
    {
        return $this->allows('manageFees', $user, $bill);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, StudentFeeInvoice $bill): bool
    {
        return $this->view($user, $bill);
    }

    /** Money records are cancelled with a reason, never deleted. */
    public function delete(User $user, StudentFeeInvoice $bill): bool
    {
        return false;
    }

    public function recordPayment(User $user, StudentFeeInvoice $bill): bool
    {
        return $this->view($user, $bill);
    }

    /** Cancelling, reversing and taking money off. The accountant may not. */
    public function approve(User $user, StudentFeeInvoice $bill): bool
    {
        return $this->allows('approveFees', $user, $bill);
    }

    private function allows(string $ability, User $user, StudentFeeInvoice $bill): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null
            && (int) $bill->tenant_id === (int) $tenant->getKey()
            && $bill->student !== null
            && Gate::forUser($user)->allows($ability, $bill->student);
    }
}
