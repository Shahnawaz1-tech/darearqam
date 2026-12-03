<?php

namespace App\Http\Middleware;

use App\Support\LocaleManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(private LocaleManager $locales) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->locales->resolve($request);
        app()->setLocale($locale);

        return $next($request);
    }
}
