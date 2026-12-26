<?php

use App\Http\Middleware\EnforceMadrasaAccess;
use App\Http\Middleware\EnsureMadrasaAdmin;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTenantRole;
use App\Http\Middleware\ResolveMadrasaHost;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetTenantContext;
use App\Jobs\CheckOnlinePayments;
use App\Jobs\MarkOverdueFeeInvoices;
use App\Jobs\PruneExpiredTenantData;
use App\Jobs\RefreshHifzMonthlySummaries;
use App\Jobs\SendAttendanceReports;
use App\Jobs\SendSyllabusAlerts;
use App\Tenancy\MadrasaDatabases;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Env;

// Apache with PHP as a module (Laragon on Windows) runs requests as threads of one
// process, and putenv() belongs to the process. One request could clear the settings
// of another half way, which showed as "No application encryption key" now and then.
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->job(new MarkOverdueFeeInvoices)
            ->dailyAt('01:00')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->job(new RefreshHifzMonthlySummaries(now()->subMonthNoOverflow()->format('Y-m')))
            ->monthlyOn(1, '02:00')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->job(new SendSyllabusAlerts)
            ->hourly()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->job(new SendAttendanceReports)
            ->hourly()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->job(new PruneExpiredTenantData)
            ->dailyAt('03:00')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->job(new CheckOnlinePayments)
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('madrasa:check')
            ->dailyAt('03:30')
            ->when(fn (): bool => MadrasaDatabases::enabled())
            ->withoutOverlapping()
            ->onOneServer();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->api(prepend: [ResolveMadrasaHost::class]);
        $middleware->web(prepend: [ResolveMadrasaHost::class], append: [
            HandleAppearance::class,
            SetTenantContext::class,
            SetLocale::class,
            EnforceMadrasaAccess::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, SetTenantContext::class);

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
