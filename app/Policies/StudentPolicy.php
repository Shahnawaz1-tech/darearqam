<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        $access = app(StudentAccess::class);

        return $access->seesWholeMadrasa($user)
            || $access->authorizedBranchId($user) !== null
                && ($user->isBranchAdmin() || $user->isTenantAccountant());
    }

    public function view(User $user, Student $student): bool
    {
        $tenant = app(TenantContext::class)->current();
        if ($tenant === null || (int) $student->tenant_id !== (int) $tenant->getKey()) {
            return false;
        }

        if ($user->isMadrasaAdmin() || $user->isBranchAdmin() || $user->isTenantAccountant()) {
            return app(StudentAccess::class)->canView($user, $student);
        }

        // The role for this madrasa decides. The legacy users.role column is not
        // consulted: it defaults to "branch_staff" on every account.
        if (app(StudentAccess::class)->canView($user, $student)) {
            return true;
        }

        if ((int) $student->user_id === (int) $user->id) {
            return true;
        }

        return $student->guardians()
            ->where('user_id', $user->id)
            ->exists();
    }

    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && app(StudentAccess::class)->authorizedBranchId($user) !== null);
    }

    public function viewSensitiveDocuments(User $user, Student $student): bool
    {
        return ! $user->isTenantAccountant()
            && $this->view($user, $student);
    }

    public function update(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && app(StudentAccess::class)->canView($user, $student));
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin();
    }

    public function restore(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin();
    }

    public function manageAcademic(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && app(StudentAccess::class)->canView($user, $student));
    }

    public function manageAttendance(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && app(StudentAccess::class)->canView($user, $student))
            || ($this->hasStaffTenantRole($user)
                && app(StudentAccess::class)->canView($user, $student));
    }

    public function manageFees(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin()
            || (($user->isBranchAdmin() || $user->isTenantAccountant())
                && app(StudentAccess::class)->canView($user, $student));
    }

    /** Concessions, cancelled bills and reversed payments. The accountant may not. */
    public function approveFees(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && app(StudentAccess::class)->canView($user, $student));
    }

    public function manageExams(User $user, Student $student): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && app(StudentAccess::class)->canView($user, $student))
            || ($this->hasStaffTenantRole($user)
                && app(StudentAccess::class)->canView($user, $student));
    }

    public function manageHifz(User $user, Student $student): bool
    {
        $tenant = app(TenantContext::class)->current();
        if ($tenant === null || (int) $student->tenant_id !== (int) $tenant->id) {
            return false;
        }

        if ($user->isMadrasaAdmin() || $user->isBranchAdmin()) {
            return app(StudentAccess::class)->canView($user, $student);
        }

        return $this->hasStaffTenantRole($user)
            && ($user->branch_id === null || (int) $user->branch_id === (int) $student->branch_id)
            && (((int) $student->hifzEnrollment?->assigned_hifz_teacher_id === (int) $user->id)
                || app(StudentAccess::class)->canView($user, $student));
    }

    private function hasStaffTenantRole(User $user): bool
    {
        $current = app(TenantContext::class)->current();

        return $current !== null
            && $user->tenants()
                ->whereKey($current->getKey())
                ->wherePivotIn('role', [
                    Tenant::ROLE_STAFF,
                    Tenant::ROLE_MEMBER,
                ])
                ->exists();
    }
}
