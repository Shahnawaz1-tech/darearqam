<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\PlatformDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stops one person's access to one madrasa. Their account, and any other
 * madrasa they belong to, keep working.
 */
class AccountSuspension
{
    public function __construct(private readonly PlanLimits $limits) {}

    public function suspend(User $user, Tenant $madrasa, User $actor, ?string $reason): void
    {
        $this->change($user, $madrasa, $actor, 'access_suspended', $reason);
    }

    public function restore(User $user, Tenant $madrasa, User $actor): void
    {
        $this->change($user, $madrasa, $actor, 'access_restored', null);
    }

    public function isSuspended(User $user, Tenant $madrasa): bool
    {
        return PlatformDatabase::table('tenant_user')->where('tenant_id', $madrasa->id)->where('user_id', $user->id)
            ->whereNotNull('suspended_at')->exists();
    }

    private function change(User $user, Tenant $madrasa, User $actor, string $action, ?string $reason): void
    {
        $suspend = $action === 'access_suspended';

        DB::transaction(function () use ($user, $madrasa, $actor, $action, $reason, $suspend): void {
            $membership = PlatformDatabase::table('tenant_user')
                ->where('tenant_id', $madrasa->id)->where('user_id', $user->id)
                ->lockForUpdate()->first();

            if ($membership === null) {
                throw ValidationException::withMessages(['action' => __('This account does not belong to this madrasa.')]);
            }
            if (($membership->suspended_at !== null) === $suspend) {
                return;
            }
            // Somebody else may have taken the place in the meantime.
            if (! $suspend && in_array($membership->role, PlanLimits::STAFF_ROLES, true)) {
                $this->limits->ensureRoom($madrasa->id, PlanLimits::STAFF);
            }

            PlatformDatabase::table('tenant_user')
                ->where('tenant_id', $madrasa->id)->where('user_id', $user->id)
                ->update([
                    'suspended_at' => $suspend ? now() : null,
                    'suspension_reason' => $suspend ? $reason : null,
                    'updated_at' => now(),
                ]);
            // A saved offline copy must not keep working after access is stopped.
            if ($suspend) {
                DB::table('offline_access_devices')
                    ->where('tenant_id', $madrasa->id)->where('user_id', $user->id)
                    ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            }

            PlatformDatabase::table('user_approval_logs')->insert([
                'user_id' => $user->id, 'performed_by' => $actor->id, 'action' => $action, 'tenant_id' => $madrasa->id,
                'previous_status' => $suspend ? 'approved' : 'suspended',
                'new_status' => $suspend ? 'suspended' : 'approved',
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }
}
