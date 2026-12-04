<?php

use App\Http\Middleware\EnsureMadrasaAdmin;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTenantRole;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetTenantContext;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // `lang` is written by the frontend (lib/i18n.ts), so it must stay unencrypted.
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'lang']);

        $middleware->web(append: [
            SetLocale::class,
            HandleAppearance::class,
            SetTenantContext::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // A single alias() call is required: Laravel's Middleware::alias()
        // REPLACES the alias map (it does not merge). Splitting aliases across
        // multiple calls silently drops the earlier ones.
        $middleware->alias([
            'tenant.role' => RequireTenantRole::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'madrasa.admin' => EnsureMadrasaAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
