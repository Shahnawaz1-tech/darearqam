<?php

namespace App\Support;

use App\Models\Tenant;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;

/** The accounts of the people who work in the open madrasa: everyone but students and parents. */
class StaffAccounts
{
    /**
     * @param  int|null  $branchId  Only the staff of this branch. Null is everyone.
     * @return list<array{id: int, name: string}>
     */
    public static function options(?int $branchId = null): array
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return array_values(PlatformDatabase::table('tenant_user')->join('users', 'users.id', '=', 'tenant_user.user_id')
            ->where('tenant_user.tenant_id', $tenantId)
            ->whereNotIn('tenant_user.role', [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT])
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
            ->orderBy('users.name')->get(['users.id', 'users.name'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name])->all());
    }
}
