<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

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
     * A branch admin may only set exams for a class of their own branch.
     */
    public function createForClass(User $user, MadrasaClass $class): bool
    {
        $tenant = app(TenantContext::class)->current();

        if ($tenant === null || (int) $class->tenant_id !== (int) $tenant->getKey()) {
            return false;
        }

        return $user->isMadrasaAdmin() || ($user->isBranchAdmin() && $this->ownsBranch($user, $class));
    }

    /**
     * The madrasa-wide grade and pass rules.
     */
    public function manageRules(User $user): bool
    {
        return $user->isMadrasaAdmin();
    }

    /**
     * Determine if the user can update the exam.
     */
    public function update(User $user, Exam $exam): bool
    {
        if (! $this->belongsToCurrentTenant($exam)) {
            return false;
        }

        // Changing or publishing an exam affects every student in it, so a
        // branch admin needs the class to be their branch's own. A class with
        // no branch is left to the owner and admin.
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && $exam->class !== null && $this->ownsBranch($user, $exam->class));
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
        return $this->update($user, $exam);
    }

    public function unpublish(User $user, Exam $exam): bool
    {
        return $this->update($user, $exam);
    }

    public function unlockResults(User $user, Exam $exam): bool
    {
        return $this->update($user, $exam);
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
            || (($user->isBranchAdmin() || $this->hasStaffTenantRole($user)) && $this->canAccessExam($user, $exam));
    }

    private function ownsBranch(User $user, MadrasaClass $class): bool
    {
        $branchId = app(StudentAccess::class)->authorizedBranchId($user);

        return $branchId !== null && (int) $class->branch_id === $branchId;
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

            // The same assignments that decide which students a teacher sees.
            return collect(['teacher_class' => 'user_id', 'timetable_slots' => 'teacher_id', 'courses' => 'teacher_id'])
                ->contains(fn (string $column, string $table): bool => DB::table($table)
                    ->where('tenant_id', $tenant->getKey())
                    ->where($column, $user->id)
                    ->where('class_id', $class->id)
                    ->exists());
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
