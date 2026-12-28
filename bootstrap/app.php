<?php

use App\Http\Middleware\EnforceMadrasaAccess;
use App\Http\Middleware\EnsureMadrasaAdmin;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureStorageRoom;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepMessageForPage;
use App\Http\Middleware\RequireTenantRole;
use App\Http\Middleware\ResolveMadrasaHost;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetTenantContext;
use App\Jobs\CheckOnlinePayments;
use App\Jobs\MarkOverdueFeeInvoices;
use App\Jobs\PruneExpiredTenantData;
use App\Jobs\RefreshHifzMonthlySummaries;
use App\Jobs\SendAttendanceReminders;
use App\Jobs\SendAttendanceReports;
use App\Jobs\SendPlanReminders;
use App\Jobs\SendSyllabusAlerts;
use App\Jobs\ServerBeat;
use App\Services\ServerCheck;
use App\Services\ServerErrors;
use App\Support\RefusedRequest;
use App\Tenancy\MadrasaDatabases;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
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
        // Signs of life, for the page "Server" and `php artisan server:check`.
        $schedule->call(fn () => ServerCheck::beat(ServerCheck::SCHEDULER))->name('server-beat')->everyMinute();
        $schedule->job(new ServerBeat)->everyFiveMinutes();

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

        $schedule->job(new SendAttendanceReminders)
            ->everyFiveMinutes()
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

        // Before the morning, so that the emails about a nearly full plan are right.
        $schedule->command('madrasa:count-files')
            ->dailyAt('01:30')
            ->timezone('Asia/Karachi')
            ->runInBackground()
            ->withoutOverlapping()
            ->onOneServer();

        // In the morning, when somebody is there to answer the emails.
        $schedule->job(new SendPlanReminders)
            ->dailyAt('09:00')
            ->timezone('Asia/Karachi')
            ->withoutOverlapping()
            ->onOneServer();

        // At night in Pakistan, in a process of its own: with many files it can take a while.
        $schedule->command('backup:run')
            ->dailyAt('02:30')
            ->timezone('Asia/Karachi')
            ->runInBackground()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('backup:try')
            ->weeklyOn(5, '04:00')
            ->timezone('Asia/Karachi')
            ->when(fn (): bool => config('backup.test_database') !== null)
            ->runInBackground()
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('madrasa:check')
            ->dailyAt('03:30')
            ->when(fn (): bool => MadrasaDatabases::enabled())
            ->withoutOverlapping()
            ->onOneServer();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SecurityHeaders::class);
        // Whom to believe is in config/trustedproxy.php. The host name is never taken from a
        // proxy's header, because many proxies pass on what the visitor wrote in it.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->api(prepend: [ResolveMadrasaHost::class]);
        $middleware->web(prepend: [ResolveMadrasaHost::class], append: [
            KeepMessageForPage::class,
            HandleAppearance::class,
            SetTenantContext::class,
            SetLocale::class,
            EnforceMadrasaAccess::class,
            HandleInertiaRequests::class,
            EnsureStorageRoom::class,
            // Only the first ten: with all of them the header was 19 KB, and nginx answers 502
            // to more than 4 to 8 KB. The page itself names every file it needs.
            AddLinkHeadersForPreloadedAssets::using(10),
        ]);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, SetTenantContext::class);
        // Around all the others, so that it also sees what they refuse.
        $middleware->appendToPriorityList(StartSession::class, KeepMessageForPage::class);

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
        // What went wrong and where, for the page "Server" and the emails of server:watch.
        $exceptions->report(fn (Throwable $error) => app(ServerErrors::class)->note($error));
        $exceptions->respond(RefusedRequest::answer(...));
    })->create();
