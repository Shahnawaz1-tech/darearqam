<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * Who works on the platform. The owner may do everything. The others may open
 * only the routes named here, so a new route is closed to them until someone
 * adds it.
 */
enum PlatformRole: string
{
    case Owner = 'owner';
    case Billing = 'billing';
    case Support = 'support';

    /** What the owner can give to someone. Another owner is only made on the server. */
    public const STAFF = [self::Billing, self::Support];

    private const EVERYONE = ['platform.home', 'platform.madrasas.index', 'platform.madrasas.show'];

    private const MONEY = [
        'platform.madrasas.subscription', 'platform.madrasas.subscription.*', 'platform.madrasas.payments.store',
        'platform.madrasas.invoices.store', 'platform.payments.*', 'platform.refunds.cancel', 'platform.invoices.*',
        'platform.reports.*',
    ];

    private const HELP = ['platform.madrasas.edit', 'platform.madrasas.update', 'platform.demo-requests.*'];

    public function mayOpen(?string $route): bool
    {
        return match ($this) {
            self::Owner => true,
            self::Billing => $route !== null && Str::is([...self::EVERYONE, ...self::MONEY], $route),
            self::Support => $route !== null && Str::is([...self::EVERYONE, ...self::HELP], $route),
        };
    }

    /** Prices, invoices, payments and what the platform earns. */
    public function seesMoney(): bool
    {
        return $this !== self::Support;
    }

    /** Requests for a demo, and the details of a madrasa. */
    public function helpsMadrasas(): bool
    {
        return $this !== self::Billing;
    }
}
