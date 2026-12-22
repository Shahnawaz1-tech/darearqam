<?php

namespace App\Support\Homepage;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/** The single madrasa whose website is public (MADRASA_PUBLIC_TENANT_ID). */
final class PublicTenant
{
    public static function find(): ?Tenant
    {
        $id = config('madrasa.public_tenant_id');

        return is_numeric($id) && (int) $id > 0 ? Tenant::query()->find((int) $id) : null;
    }

    /** Whether the madrasa's website is also what visitors get at "/". */
    public static function isHomepage(): bool
    {
        return (bool) config('madrasa.site_is_home') && self::find() !== null;
    }

    /**
     * Run tenant-scoped queries as the given madrasa, then restore the caller's
     * context. Guests have no context of their own.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Tenant $tenant, Closure $callback): mixed
    {
        $context = app(TenantContext::class);
        $previousTenant = $context->current();
        $previousTenants = $context->tenants();
        $context->initialize(new Collection([$tenant]), $tenant);

        try {
            return $callback();
        } finally {
            $context->initialize($previousTenants, $previousTenant);
        }
    }
}
