<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;

final class LocaleManager
{
    /**
     * @var array<string, array{label: string, native: string, direction: 'ltr'|'rtl'}>
     */
    public const LOCALES = [
        'en' => ['label' => 'English', 'native' => 'English', 'direction' => 'ltr'],
        'ur' => ['label' => 'Urdu', 'native' => 'اردو', 'direction' => 'rtl'],
        'ar' => ['label' => 'Arabic', 'native' => 'العربية', 'direction' => 'rtl'],
    ];

    /** @phpstan-assert-if-true string $locale */
    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::LOCALES);
    }

    public static function direction(string $locale): string
    {
        return self::LOCALES[$locale]['direction'];
    }

    public function resolve(Request $request, TenantContext $tenantContext): string
    {
        $user = $request->user();
        if (! $user) {
            $guestLocale = $request->session()->get('locale');

            if (self::isSupported($guestLocale)) {
                return $guestLocale;
            }

            // The madrasa's own website opens in Urdu until a visitor chooses.
            $onMadrasaSite = $request->routeIs('madrasa.*', 'madrasa-site.*')
                || ($request->routeIs('home', 'results.*') && PublicTenant::isHomepage());

            return $onMadrasaSite ? 'ur' : 'en';
        }

        if ($user instanceof User && self::isSupported($user->locale)) {
            return $user->locale;
        }

        $tenant = $tenantContext->current();
        if ($tenant instanceof Tenant && self::isSupported($tenant->default_locale)) {
            return $tenant->default_locale;
        }

        return 'en';
    }
}
