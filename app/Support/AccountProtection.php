<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;

/**
 * User accounts are global, while madrasa admins manage them per madrasa.
 * These rules limit what one madrasa may change on an account. They apply to
 * other people's accounts; callers handle the signed-in user separately.
 */
final class AccountProtection
{
    /** Owners and the platform's people may not be edited, suspended or removed by anyone else. */
    public static function isProtected(User $target, ?string $roleInTenant): bool
    {
        return $target->platformRole() !== null || $roleInTenant === Tenant::ROLE_OWNER;
    }

    /** A shared account's global details do not belong to any single madrasa. */
    public static function isShared(User $target, Tenant $tenant): bool
    {
        if ($target->registration_tenant_id !== null && (int) $target->registration_tenant_id !== (int) $tenant->id) {
            return true;
        }

        return $target->tenants()->where('tenants.id', '!=', $tenant->id)->exists();
    }
}
