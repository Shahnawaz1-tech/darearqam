<?php

namespace App\Policies;

use App\Models\StaffAttendance;
use App\Models\User;
use App\Tenancy\TenantContext;

class StaffAttendancePolicy
{
    /**
     * Determine if the user can view any staff attendance records.
     */
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    /**
     * Determine if the user can view the staff attendance record.
     */
    public function view(User $user, StaffAttendance $staffAttendance): bool
    {
        if (! $this->belongsToCurrentTenant($staffAttendance)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        if ($user->isBranchAdmin()) {
            return $this->isSameBranch($user, $staffAttendance->user);
        }

        return false;
    }

    /**
     * Determine if the user can create staff attendance records.
     */
    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    /**
     * Determine if the user can delete the staff attendance record.
     */
    public function delete(User $user, StaffAttendance $staffAttendance): bool
    {
        if (! $this->belongsToCurrentTenant($staffAttendance)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        if ($user->isBranchAdmin()) {
            return $this->isSameBranch($user, $staffAttendance->user);
        }

        return false;
    }

    /**
     * Check if the staff attendance record belongs to the current tenant.
     */
    private function belongsToCurrentTenant(StaffAttendance $staffAttendance): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $staffAttendance->tenant_id === (int) $tenant->getKey();
    }

    /**
     * Check if the staff member is in the same branch as the user.
     */
    private function isSameBranch(User $user, User $staff): bool
    {
        if ($user->branch_id === null || $staff->branch_id === null) {
            return false;
        }

        return (int) $user->branch_id === (int) $staff->branch_id;
    }
}