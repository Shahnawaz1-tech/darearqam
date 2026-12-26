<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a madrasa within what its plan allows. Called by the models themselves,
 * so no way of adding a student, a staff login or a branch can skip it. What a
 * madrasa already has is never touched, also when a smaller plan is chosen.
 */
class PlanLimits
{
    public const STUDENT = 'student';

    public const STAFF = 'staff';

    public const BRANCH = 'branch';

    public const KINDS = [self::STUDENT, self::STAFF, self::BRANCH];

    /** Everyone who works in the madrasa. Its owner needs no place. */
    public const STAFF_ROLES = [
        Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT,
        Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_COMPUTER_OPERATOR,
    ];

    /** @param value-of<self::KINDS> $kind */
    public function ensureRoom(int $tenantId, string $kind): void
    {
        if (Tenant::query()->find($tenantId)?->planLimit($kind) === null) {
            return;
        }

        // One at a time, so two cannot both take the last place.
        $limit = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail()->planLimit($kind);

        if ($limit !== null && $this->used($tenantId, $kind) >= $limit) {
            throw ValidationException::withMessages(["{$kind}_limit" => match ($kind) {
                self::STAFF => __('All staff logins are used. Staff logins in the plan of this madrasa: :limit. Stop a login that is not needed, or the owner can ask the software office for more.', ['limit' => $limit]),
                self::BRANCH => __('All branches are used. Active branches in the plan of this madrasa: :limit. The owner can ask the software office for more.', ['limit' => $limit]),
                default => __('All student places are used. Active students in the plan of this madrasa: :limit. The owner can ask the software office for more.', ['limit' => $limit]),
            }]);
        }
    }

    /** For someone whose whole account was stopped: another person may have taken the place since. */
    public function ensureRoomToReturn(int $tenantId, User $user): void
    {
        $works = TenantMembership::query()->where('tenant_id', $tenantId)->where('user_id', $user->id)
            ->whereIn('role', self::STAFF_ROLES)->whereNull('suspended_at')->exists();

        if ($works && ! $user->is_active) {
            $this->ensureRoom($tenantId, self::STAFF);
        }
    }

    /**
     * Someone whose access or whole account is stopped takes no place.
     *
     * @param  value-of<self::KINDS>  $kind
     */
    public function used(int $tenantId, string $kind): int
    {
        return match ($kind) {
            self::STAFF => TenantMembership::query()->where('tenant_id', $tenantId)
                ->whereIn('role', self::STAFF_ROLES)->whereNull('suspended_at')
                ->whereIn('user_id', User::query()->where('is_active', true)->select('id'))->count(),
            self::BRANCH => Branch::query()->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenantId)->where('is_active', true)->count(),
            default => Student::query()->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenantId)->where('status', 'active')->count(),
        };
    }
}
