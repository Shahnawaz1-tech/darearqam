<?php

namespace App\Policies;

use App\Models\SyllabusCoverage;
use App\Models\SyllabusTarget;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SyllabusPolicy
{
    public function viewAny(User $user): bool
    {
        $role = $this->role($user);

        return in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_COMPUTER_OPERATOR], true);
    }

    public function viewCoverage(User $user, SyllabusCoverage $coverage): bool
    {
        if (! $this->belongsToCurrentTenant($coverage->target)) {
            return false;
        }

        return $this->manageTargets($user, $coverage->target)
            || ($this->role($user) === Tenant::ROLE_STAFF && (int) $coverage->teacher_id === (int) $user->id
                && $this->assignedId((int) $user->id, $coverage->target))
            || ($this->role($user) === Tenant::ROLE_COMPUTER_OPERATOR
                && $this->assignedId((int) $coverage->teacher_id, $coverage->target));
    }

    public function manageTargets(User $user, SyllabusTarget|string|null $target = null): bool
    {
        $role = $this->role($user);
        if (in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true)) {
            return true;
        }
        if ($role !== Tenant::ROLE_BRANCH_ADMIN) {
            return false;
        }
        if ($target instanceof SyllabusTarget) {
            return $target->madrasaClass !== null && Gate::forUser($user)->allows('view', $target->madrasaClass);
        }

        return app(StudentAccess::class)->authorizedBranchId($user) !== null;
    }

    public function viewTarget(User $user, SyllabusTarget $target): bool
    {
        if (! $this->belongsToCurrentTenant($target)) {
            return false;
        }

        return $this->manageTargets($user, $target)
            || $this->role($user) === Tenant::ROLE_COMPUTER_OPERATOR
            || ($this->role($user) === Tenant::ROLE_STAFF && $this->assigned($user, $target));
    }

    public function submitCoverage(User $user, SyllabusTarget $target, ?int $teacherId = null): bool
    {
        if (! $this->belongsToCurrentTenant($target)) {
            return false;
        }

        $role = $this->role($user);
        if ($this->manageTargets($user, $target)) {
            return $teacherId !== null && $this->assignedId($teacherId, $target);
        }
        if ($role === Tenant::ROLE_COMPUTER_OPERATOR) {
            return $teacherId !== null && $this->assignedId($teacherId, $target);
        }

        return $role === Tenant::ROLE_STAFF
            && (int) ($teacherId ?? $user->id) === (int) $user->id
            && $this->assigned($user, $target);
    }

    public function belongsToCurrentTenant(SyllabusTarget $target): bool
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return $tenantId !== null && (int) $target->tenant_id === (int) $tenantId;
    }

    private function role(User $user): ?string
    {
        $tenant = app(TenantContext::class)->current();
        if ($tenant === null) {
            return null;
        }

        return $user->tenants()->whereKey($tenant->getKey())->value('tenant_user.role');
    }

    private function assigned(User $user, SyllabusTarget $target): bool
    {
        return $this->assignedId((int) $user->id, $target);
    }

    private function assignedId(int $teacherId, SyllabusTarget $target): bool
    {
        $tenantId = (int) $target->tenant_id;
        $teacherIsStaff = PlatformDatabase::table('tenant_user')->where('tenant_id', $tenantId)
            ->where('user_id', $teacherId)->where('role', Tenant::ROLE_STAFF)->exists();

        if (! $teacherIsStaff) {
            return false;
        }

        return ((int) $target->subject?->teacher_id === $teacherId)
            || DB::table('teacher_subject')->where('tenant_id', $tenantId)
                ->where('subject_id', $target->subject_id)->where('teacher_id', $teacherId)->exists()
            || DB::table('teacher_class')->where('tenant_id', $tenantId)
                ->where('class_id', $target->class_id)->where('user_id', $teacherId)->exists();
    }
}
