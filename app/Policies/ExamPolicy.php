<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;

class ExamPolicy
{
    /**
     * Determine if the user can view any exams.
     */
    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() 
            || $user->isBranchAdmin() 
            || $this->hasStaffTenantRole($user);
    }

    /**
     * Determine if the user can view the exam.
     */
    public function view(User $user, Exam $exam): bool
    {
        if (! $this->belongsToCurrentTenant($exam)) {
            return false;
        }

        if ($user->isMadrasaAdmin()) {
            return true;
        }

        if ($user->isBranchAdmin() || $this->hasStaffTenantRole($user)) {
            return $this->canAccessExam($user, $exam);
        }

        return false;
    }

    /**
     * Determine if the user can create exams.
     */
    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    /**
     * Determine if the user can update the exam.
     */
    public function update(User $user, Exam $exam): bool
    {
        if (! $this->belongsToCurrentTenant($exam)) {
            return false;
        }

        return $user->isMadrasaAdmin() 
            || ($user->isBranchAdmin() && $this->canAccessExam($user, $exam));
    }

    /**
     * Determine if the user can delete the exam.
     */
    public function delete(User $user, Exam $exam): bool
    {
        if (! $this->belongsToCurrentTenant($exam)) {
            return false;
        }

        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can publish the exam.
     */
    public function publish(User $user, Exam $exam): bool
    {
        if (! $this->belongsToCurrentTenant($exam)) {
            return false;
        }

        return $user->isMadrasaAdmin() 
            || ($user->isBranchAdmin() && $this->canAccessExam($user, $exam));
    }

    public function unpublish(User $user, Exam $exam): bool
    {
        return $this->publish($user, $exam);
    }

    public function unlockResults(User $user, Exam $exam): bool
    {
        return $this->publish($user, $exam);
    }

    /**
     * Determine if the user can enter exam results.
     */
    public function enterResults(User $user, Exam $exam): bool
    {
        if (! $this->belongsToCurrentTenant($exam)) {
            return false;
        }

        return $user->isMadrasaAdmin() 
            || ($user->isBranchAdmin() && $this->canAccessExam($user, $exam))
            || ($this->hasStaffTenantRole($user) && $this->canAccessExam($user, $exam));
    }

    /**
     * Check if the exam belongs to the current tenant.
     */
    private function belongsToCurrentTenant(Exam $exam): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && (int) $exam->tenant_id === (int) $tenant->getKey();
    }

    /**
     * Check if the user can access this exam (branch-level check for branch users).
     */
    private function canAccessExam(User $user, Exam $exam): bool
    {
        // Load the class to check branch_id
        $class = $exam->class;
        
        if ($class === null) {
            return false;
        }

        if ($user->isBranchAdmin()) {
            $branchId = app(StudentAccess::class)->authorizedBranchId($user);
            
            if ($branchId === null) {
                return false;
            }

            // If class has no branch_id, accessible to all branch admins in tenant
            if ($class->branch_id === null) {
                return true;
            }

            return (int) $class->branch_id === $branchId;
        }

        // For staff, check if they're assigned to the class
        if ($this->hasStaffTenantRole($user)) {
            $tenant = app(TenantContext::class)->current();
            
            if ($tenant === null) {
                return false;
            }

            return \Illuminate\Support\Facades\DB::table('teacher_class')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $user->id)
                ->where('class_id', $class->id)
                ->exists();
        }

        return false;
    }

    /**
     * Check if the user has staff or member role in the current tenant.
     */
    private function hasStaffTenantRole(User $user): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null
            && $user->tenants()
                ->whereKey($tenant->getKey())
                ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
                ->exists();
    }
}
