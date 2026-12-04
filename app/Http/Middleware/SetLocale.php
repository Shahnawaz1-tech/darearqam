<?php

namespace App\Http\Middleware;

use App\Support\LocaleManager;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(
        private readonly LocaleManager $localeManager,
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->localeManager->resolve($request, $this->tenantContext);

        app()->setLocale($locale);

        return $next($request);
    }
}
