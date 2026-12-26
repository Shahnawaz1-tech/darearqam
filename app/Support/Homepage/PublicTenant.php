<?php

namespace App\Support\Homepage;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * The madrasa whose website a visitor is reading: the one whose own address was
 * opened, or the one in /m/{site}, else the one named in MADRASA_PUBLIC_TENANT_ID.
 */
final class PublicTenant
{
    private const CHOSEN = 'public_madrasa';

    public static function find(): ?Tenant
    {
        // At a madrasa's own address it is that madrasa or nothing, never another one.
        if ($madrasa = MadrasaHost::current()) {
            return self::isOpen($madrasa) || self::canPreview(request(), $madrasa) ? $madrasa : null;
        }

        return self::chosen() ?? self::configured();
    }

    /** The madrasa that owns /madrasa and, if wanted, "/". Closed while suspended. */
    public static function configured(): ?Tenant
    {
        $id = config('madrasa.public_tenant_id');

        return is_numeric($id) && (int) $id > 0
            ? Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->find((int) $id)
            : null;
    }

    public static function choose(Request $request, Tenant $tenant): void
    {
        $request->attributes->set(self::CHOSEN, $tenant);
    }

    /** Whether visitors may read this madrasa's website. */
    public static function isOpen(Tenant $tenant): bool
    {
        return $tenant->status === Tenant::STATUS_ACTIVE
            && ($tenant->website_enabled || self::isConfigured($tenant));
    }

    public static function isConfigured(Tenant $tenant): bool
    {
        return (int) config('madrasa.public_tenant_id') === (int) $tenant->getKey();
    }

    /** Its owner and admins may look before it is open. */
    public static function canPreview(Request $request, Tenant $tenant): bool
    {
        $user = $request->user();

        return $user instanceof User
            && $tenant->status === Tenant::STATUS_ACTIVE
            && $user->tenants()->whereKey($tenant->getKey())
                ->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN])
                ->wherePivotNull('suspended_at')->exists();
    }

    /** Whether the madrasa's website is also what visitors get at "/". */
    public static function isHomepage(): bool
    {
        if (MadrasaHost::current() !== null) {
            return self::find() !== null;
        }

        return (bool) config('madrasa.site_is_home') && self::configured() !== null;
    }

    /** Where this visitor's links start: /m/{site} or /madrasa. */
    public static function base(): string
    {
        $chosen = self::chosen();

        return $chosen === null ? '/madrasa' : '/m/'.$chosen->slug;
    }

    /** The one address search engines should use for a page: a path here, or a full address elsewhere. */
    public static function canonicalPath(Tenant $tenant, string $page = ''): string
    {
        if ($own = MadrasaHost::url($tenant, $page === '' ? '/' : "madrasa/{$page}")) {
            return $own;
        }

        if (! self::isConfigured($tenant)) {
            return rtrim("/m/{$tenant->slug}/{$page}", '/');
        }

        return $page === '' && self::isHomepage() ? '/' : rtrim("/madrasa/{$page}", '/');
    }

    /** A page of this madrasa's website, to give to people. Null while it has no address. */
    public static function link(Tenant $tenant, string $page = ''): ?string
    {
        return MadrasaHost::url($tenant, $page === '' ? '/' : "madrasa/{$page}")
            ?? ($tenant->slug === null ? null : url(rtrim("m/{$tenant->slug}/{$page}", '/')));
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

    private static function chosen(): ?Tenant
    {
        $chosen = request()->attributes->get(self::CHOSEN);

        return $chosen instanceof Tenant ? $chosen : null;
    }
}
