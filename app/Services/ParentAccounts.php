<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The parent's login that belongs to a guardian of an admitted student. Used
 * when a student is added, and when a waiting admission is completed.
 */
class ParentAccounts
{
    /**
     * Finds the parent's account by email, or makes one if asked. Someone else's
     * account is only invited: it is linked after its owner accepts.
     *
     * @return array{login: User|null, created: bool, invited: bool}
     */
    public function forGuardian(Tenant $tenant, string $email, string $name, ?string $phone, bool $create, User $by): array
    {
        $parent = User::query()->where('email', $email)->first();
        if ($parent !== null && ! $parent->is_parent_account) {
            abort(422, __('That email address is already used by a non-parent account.'));
        }
        if ($parent !== null) {
            $membership = $parent->tenants()->whereKey($tenant->id)->first();
            if ($membership !== null && $membership->pivot->role !== Tenant::ROLE_PARENT) {
                abort(422, __('That email is linked to a non-parent role in this madrasa.'));
            }
            if ($membership !== null) {
                return ['login' => $parent, 'created' => false, 'invited' => false];
            }
            $pending = TenantInvitation::query()->where('tenant_id', $tenant->id)->forUser($parent)->pending()->first();
            if ($pending !== null && $pending->role !== Tenant::ROLE_PARENT) {
                abort(422, __('That email has a pending invitation for another role in this madrasa.'));
            }
            app(TenantInvitations::class)->invite($tenant, $parent, Tenant::ROLE_PARENT, $by);

            return ['login' => null, 'created' => false, 'invited' => true];
        }
        if (! $create) {
            return ['login' => null, 'created' => false, 'invited' => false];
        }

        $parent = User::create(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => Str::password(32)]);
        $parent->forceFill([
            'email_verified_at' => now(),
            'is_parent_account' => true,
            'is_active' => true,
            'must_change_password' => true,
        ])->save();
        $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);

        return ['login' => $parent, 'created' => true, 'invited' => false];
    }
}
