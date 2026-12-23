<?php

namespace App\Support;

use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Centralizes student visibility rules for tenant and branch access. */
class StudentAccess
{
    /** @return Builder<Student> */
    public function scopeStudents(User $user): Builder
    {
        $query = Student::query();
        $this->scope($query, $user);

        return $query;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scope(Builder $query, User $user): Builder
    {
        if ($this->seesWholeMadrasa($user)) {
            return $query;
        }

        if ($user->isBranchAdmin() || $user->isTenantAccountant()) {
            $branchId = $this->authorizedBranchId($user);

            return $branchId === null
                ? $query->whereRaw('1 = 0')
                : $query->where('students.branch_id', $branchId);
        }

        $tenantId = app(TenantContext::class)->current()?->getKey();
        if ($tenantId === null || ! $this->hasStaffTenantRole($user)) {
            return $query->whereRaw('1 = 0');
        }

        $classIds = DB::table('teacher_class')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->select('class_id')
            ->union(DB::table('timetable_slots')->where('tenant_id', $tenantId)->where('teacher_id', $user->id)->select('class_id'))
            ->union(DB::table('courses')->where('tenant_id', $tenantId)->where('teacher_id', $user->id)->select('class_id'));

        return $query->whereIn('students.class_id', $classIds)
            ->when($user->branch_id !== null, fn (Builder $q) => $q->where('students.branch_id', $user->branch_id));
    }

    public function canView(User $user, Student $student): bool
    {
        $tenant = app(TenantContext::class)->current();
        if ($tenant === null || (int) $student->tenant_id !== (int) $tenant->getKey()) {
            return false;
        }

        if ($this->seesWholeMadrasa($user)) {
            return true;
        }

        if ($user->isBranchAdmin() || $user->isTenantAccountant()) {
            $branchId = $this->authorizedBranchId($user);

            return $branchId !== null && (int) $student->branch_id === $branchId;
        }

        return $this->scope(Student::query(), $user)->whereKey($student->getKey())->exists();
    }

    /**
     * Owners, admins, and an accountant who has not been given a branch.
     * A branch that is set but belongs elsewhere grants nothing.
     */
    public function seesWholeMadrasa(User $user): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->branch_id === null && $user->isTenantAccountant());
    }

    public function authorizedBranchId(User $user): ?int
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();
        $branchId = $user->branch_id;

        if ($tenantId === null || $branchId === null) {
            return null;
        }

        $belongsToTenant = DB::table('branches')
            ->where('id', $branchId)
            ->where('tenant_id', $tenantId)
            ->exists();

        return $belongsToTenant ? (int) $branchId : null;
    }

    /**
     * The branch a user's lists are limited to. Null means the whole madrasa.
     * 0 matches no branch: a branch admin who has not been given one, or a
     * branch that belongs elsewhere, sees nothing.
     */
    public function branchLimit(User $user): ?int
    {
        if ($this->seesWholeMadrasa($user)) {
            return null;
        }
        if ($user->branch_id === null) {
            return $user->isBranchAdmin() ? 0 : null;
        }

        return $this->authorizedBranchId($user) ?? 0;
    }

    /**
     * Sections of one branch. A section without its own branch belongs to the
     * branch of its class.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeSections(Builder $query, int $branchId): Builder
    {
        return $query->where(fn (Builder $section) => $section->where('student_sections.branch_id', $branchId)
            ->orWhere(fn (Builder $inherited) => $inherited->whereNull('student_sections.branch_id')
                ->whereHas('class', fn (Builder $class) => $class->where('classes.branch_id', $branchId))));
    }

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
