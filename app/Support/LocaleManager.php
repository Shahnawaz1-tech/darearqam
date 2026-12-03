<?php

namespace App\Support;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;

class LocaleManager
{
    public const SUPPORTED = ['en', 'ur', 'ar'];

    public function resolve(Request $request): string
    {
        $user = $request->user();
        if ($user instanceof User && in_array((string) $user->locale, self::SUPPORTED, true)) {
            return (string) $user->locale;
        }

        if (! $user instanceof User) {
            $sessionLocale = (string) $request->session()->get('locale', '');
            if (in_array($sessionLocale, self::SUPPORTED, true)) {
                return $sessionLocale;
            }
        }

        $tenant = app(TenantContext::class)->current();
        if ($tenant !== null && in_array((string) $tenant->default_locale, self::SUPPORTED, true)) {
            return (string) $tenant->default_locale;
        }

        return 'en';
    }

    public function isRtl(string $locale): bool
    {
        return in_array($locale, ['ur', 'ar'], true);
    }

    public function set(Request $request, string $locale): void
    {
        abort_unless(in_array($locale, self::SUPPORTED, true), 422, 'Unsupported locale.');

        $request->session()->put('locale', $locale);

        $user = $request->user();
        if ($user instanceof User) {
            $user->forceFill(['locale' => $locale])->save();
        }

        app()->setLocale($locale);
    }
}
