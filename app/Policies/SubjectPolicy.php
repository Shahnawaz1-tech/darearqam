<?php

namespace App\Policies;

use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SubjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin() || $this->isStaff($user);
    }

    public function view(User $user, Subject $subject): bool
    {
        if (! $this->belongsToCurrentTenant($subject)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        // A branch admin sees what is taught in the branch.
        if ($user->isBranchAdmin()) {
            $branchId = app(StudentAccess::class)->authorizedBranchId($user);

            return $branchId !== null && (MadrasaClass::query()->whereKey($subject->class_id)->where('branch_id', $branchId)->exists()
                || $subject->classes()->where('classes.branch_id', $branchId)->exists());
        }

        // Teacher can view only subjects assigned to them
        if ($this->isStaff($user)) {
            return (int) $subject->teacher_id === (int) $user->id
                || $this->teacherAssignedToClass($user, (int) $subject->class_id);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    public function update(User $user, Subject $subject): bool
    {
        if (! $this->belongsToCurrentTenant($subject)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        // Teacher can update only subjects directly assigned to them
        if ($this->isStaff($user)) {
            return (int) $subject->teacher_id === (int) $user->id;
        }

        return false;
    }

    public function delete(User $user, Subject $subject): bool
    {
        if (! $this->belongsToCurrentTenant($subject)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    private function belongsToCurrentTenant(Subject $subject): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $subject->tenant_id === (int) $tenant->getKey();
    }

    private function isStaff(User $user): bool
    {
        $tenant = app(TenantContext::class)->current();

        if ($tenant === null) {
            return false;
        }

        return $user->tenants()
            ->whereKey($tenant->getKey())
            ->wherePivotIn('role', ['staff', 'member'])
            ->exists();
    }

    private function teacherAssignedToClass(User $user, int $classId): bool
    {
        $tenant = app(TenantContext::class)->current();

        if ($tenant === null) {
            return false;
        }

        return DB::table('teacher_class')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->id)
            ->where('class_id', $classId)
            ->exists();
    }
}
