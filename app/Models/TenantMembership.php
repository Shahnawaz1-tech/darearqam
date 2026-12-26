<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
use App\Services\PlanLimits;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $tenant_id
 * @property int $user_id
 * @property string $role
 * @property int|null $branch_id
 * @property string|null $suspended_at
 * @property string|null $suspension_reason
 */
class TenantMembership extends Pivot
{
    use OnPlatform;

    protected $table = 'tenant_user';

    /**
     * Whoever starts to work in the madrasa needs a place in its plan. Someone
     * who already does keeps it when the role changes, and so does an owner who
     * hands the madrasa over.
     */
    protected static function booted(): void
    {
        $works = fn (?string $role): bool => in_array($role, PlanLimits::STAFF_ROLES, true);

        static::creating(function (TenantMembership $membership) use ($works): void {
            if ($works($membership->role)) {
                app(PlanLimits::class)->ensureRoom((int) $membership->tenant_id, PlanLimits::STAFF);
            }
        });
        static::updating(function (TenantMembership $membership) use ($works): void {
            $before = $membership->getOriginal('role');
            if ($works($membership->role) && ! $works($before) && $before !== Tenant::ROLE_OWNER) {
                app(PlanLimits::class)->ensureRoom((int) $membership->tenant_id, PlanLimits::STAFF);
            }
        });
    }
}
