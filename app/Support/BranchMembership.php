<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Connection;
use InvalidArgumentException;

/**
 * The one place that reads and writes a person's branch. It lives on the
 * membership (tenant_user). No branch means unassigned, never "all branches".
 */
class BranchMembership
{
    public function of(User $user, int $tenantId): ?int
    {
        $branchId = PlatformDatabase::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getKey())
            ->value('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }

    /**
     * Limit a query over people to members of one branch of the current madrasa.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function limit(Builder $query, int $branchId, string $userColumn = 'users.id', ?int $tenantId = null): Builder
    {
        $tenantId ??= app(TenantContext::class)->current()?->getKey();

        // People's own records are asked by number when the memberships are in another database.
        $connection = $query->getConnection();
        if (app(MadrasaDatabases::class)->split() && $connection instanceof Connection && $connection->getName() !== PlatformDatabase::name()) {
            $query->whereIn($userColumn, PlatformDatabase::table('tenant_user')
                ->where('tenant_id', $tenantId ?? 0)->where('branch_id', $branchId)->pluck('user_id'));

            return $query;
        }

        $query->whereExists(fn ($member) => $member->selectRaw('1')
            ->from('tenant_user as branch_member')
            ->whereColumn('branch_member.user_id', $userColumn)
            // An unknown madrasa matches nobody.
            ->where('branch_member.tenant_id', $tenantId ?? 0)
            ->where('branch_member.branch_id', $branchId));

        return $query;
    }

    public function assign(Tenant $tenant, User $user, ?Branch $branch): void
    {
        if ($branch !== null && (int) $branch->tenant_id !== (int) $tenant->getKey()) {
            throw new InvalidArgumentException('The branch belongs to another madrasa.');
        }

        PlatformDatabase::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->update(['branch_id' => $branch?->getKey(), 'updated_at' => now()]);
    }
}
