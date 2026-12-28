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

        return self::of($user instanceof User ? $user : null, $tenantContext->current());
    }

    /**
     * The language somebody sees the site in, for a message to them. Not config('app.locale'):
     * that follows the person who is signed in now, so a parent would read the language of the office.
     */
    public static function of(?User $person, ?Tenant $tenant): string
    {
        foreach ([$person?->getAttribute('locale'), $tenant?->default_locale] as $locale) {
            if (self::isSupported($locale)) {
                return $locale;
            }
        }

        return 'en';
    }
}
