<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Support\DomainName;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\Request;

/**
 * The web addresses of madrasas: name.example.com, and a verified domain of
 * their own. PLATFORM_DOMAIN switches this on. Without it every madrasa is at
 * /m/name on the one address, whatever that is.
 *
 * The host name of a request is written by the visitor, so it only ever finds a
 * madrasa here. What someone may do there is still decided by their membership.
 * A name nobody registered is refused, or it would end up in the links of emails.
 */
final class MadrasaHost
{
    private const KEY = 'madrasa_host';

    /** The platform's own domain, or null while madrasas have no address of their own. */
    public static function domain(): ?string
    {
        return DomainName::clean(config('madrasa.domain')) ?: null;
    }

    public static function isMain(string $host): bool
    {
        $domain = self::domain();
        $main = self::part(PHP_URL_HOST) ?? '';

        if ($domain !== null) {
            return in_array($host, [$domain, "www.{$domain}", $main], true);
        }

        // One address for everything. That one is known too, once APP_URL was filled in.
        return ! config('security.known_hosts_only') || ! self::hasMainAddress()
            || preg_replace('/^www\./', '', $host) === preg_replace('/^www\./', '', $main);
    }

    /** Whether APP_URL names a real address, not the one it has before anybody sets it. */
    public static function hasMainAddress(): bool
    {
        return ! in_array(self::part(PHP_URL_HOST), [null, 'localhost', '127.0.0.1'], true);
    }

    /** The madrasa at this host name, unless it is not approved yet, turned down or deleted. */
    public static function find(string $host): ?Tenant
    {
        $domain = self::domain();

        if ($domain === null || self::isMain($host)) {
            return null;
        }

        $madrasa = str_ends_with($host, ".{$domain}")
            ? Tenant::query()->where('slug', substr($host, 0, -strlen(".{$domain}")))->first()
            : TenantDomain::query()->whereNotNull('verified_at')
                // Whoever has example.com also has www.example.com.
                ->whereIn('host', [$host, preg_replace('/^www\./', '', $host)])
                ->orderByRaw('host = ? desc', [$host])->first()?->madrasa;

        return $madrasa !== null && ! in_array($madrasa->status, Tenant::NOT_OPEN, true) ? $madrasa : null;
    }

    public static function choose(Request $request, Tenant $madrasa): void
    {
        $request->attributes->set(self::KEY, $madrasa);
    }

    /** The madrasa whose own address this request came to. Null on the main address. */
    public static function current(): ?Tenant
    {
        $madrasa = request()->attributes->get(self::KEY);

        return $madrasa instanceof Tenant ? $madrasa : null;
    }

    /** Whether a record of this madrasa may be shown at the address of this request. */
    public static function allows(int $tenantId): bool
    {
        $madrasa = self::current();

        return $madrasa === null || (int) $madrasa->getKey() === $tenantId;
    }

    /**
     * The host name to send people to. The madrasa whose website is the main
     * address needs no other, unless it has a domain of its own.
     */
    public static function of(Tenant $madrasa): ?string
    {
        $domain = self::domain();

        if ($domain === null) {
            return null;
        }

        $own = TenantDomain::query()->where('tenant_id', $madrasa->getKey())
            ->where('is_primary', true)->whereNotNull('verified_at')->value('host');

        if (is_string($own)) {
            return $own;
        }

        return $madrasa->slug === null || PublicTenant::isConfigured($madrasa) ? null : "{$madrasa->slug}.{$domain}";
    }

    /** A page at the madrasa's own address, or null when it has none. */
    public static function url(Tenant $madrasa, string $path = '/'): ?string
    {
        $host = self::of($madrasa);

        return $host === null ? null : self::address($host, $path);
    }

    /** Where people ask for an account in this madrasa, or null while it has no name of its own. */
    public static function registration(Tenant $madrasa): ?string
    {
        return self::url($madrasa, 'register')
            ?? ($madrasa->slug === null ? null : route('register', ['madrasa' => $madrasa->slug]));
    }

    /** Written with the scheme and port of the main address: they share one server. */
    public static function address(string $host, string $path = '/'): string
    {
        $port = self::part(PHP_URL_PORT);

        return (self::part(PHP_URL_SCHEME) ?? 'https').'://'.$host.($port === null ? '' : ":{$port}").'/'.ltrim($path, '/');
    }

    public static function mainUrl(string $path = '/'): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * A link that must still work in years, such as a code printed on a card. A
     * madrasa can change its address, the main one stays.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function lastingRoute(string $name, array $parameters = []): string
    {
        return self::current() === null
            ? route($name, $parameters)
            : self::mainUrl(route($name, $parameters, absolute: false));
    }

    private static function part(int $component): ?string
    {
        $part = parse_url((string) config('app.url'), $component);

        return is_string($part) || is_int($part) ? strtolower((string) $part) : null;
    }
}
