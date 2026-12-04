<?php

namespace App\Http\Middleware;

use App\Support\LocaleManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the UI language chosen in the frontend (the plain `lang` cookie written
 * by resources/js/lib/i18n.ts) so validation errors, auth messages and server
 * generated notifications come back in the same language as the interface.
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'ur'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie('lang');

        if (is_string($locale) && in_array($locale, self::SUPPORTED, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
