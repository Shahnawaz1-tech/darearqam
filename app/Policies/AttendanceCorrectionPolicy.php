<?php

namespace App\Policies;

use App\Models\AttendanceCorrection;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;

/** Corrections are answered by the office, for its own branch, and never by the person they are about. */
class AttendanceCorrectionPolicy
{
    public function __construct(private readonly StudentAccess $access, private readonly TenantContext $context) {}

    public function decide(User $user, AttendanceCorrection $correction): bool
    {
        if ($correction->tenant_id !== (int) $this->context->current()?->getKey() || $correction->user_id === $user->id) {
            return false;
        }
        if ($user->isMadrasaAdmin()) {
            return true;
        }
        $branchId = $user->isBranchAdmin() ? $this->access->authorizedBranchId($user) : null;

        return $branchId !== null && ($correction->user_id !== null
            ? $correction->user?->branch_id === $branchId
            : (int) $correction->student?->branch_id === $branchId);
    }

    /** Taken back by whoever asked, while nobody has answered. */
    public function withdraw(User $user, AttendanceCorrection $correction): bool
    {
        return $correction->tenant_id === (int) $this->context->current()?->getKey() && $correction->requested_by === $user->id;
    }
}
