<?php

namespace App\Providers;

use App\Models\AttendanceQrCredential;
use App\Models\Branch;
use App\Models\OfflineAccessDevice;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\MadrasaCodes;
use App\Services\MadrasaCounts;
use App\Services\MadrasaPeople;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEvent;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Madrasas with a database of their own. Without MADRASA_OWN_DATABASES this does nothing. */
class MadrasaDatabaseServiceProvider extends ServiceProvider
{
    /** What Laravel itself keeps for the platform, while the default connection follows the madrasa. */
    private const PLATFORM_CONNECTIONS = [
        'session.connection', 'cache.stores.database.connection', 'cache.stores.database.lock_connection',
        'queue.connections.database.connection', 'queue.batching.database', 'queue.failed.database',
        'auth.passwords.users.connection',
    ];

    public function register(): void
    {
        $this->app->singleton(MadrasaDatabases::class);
        $this->app->scoped(MadrasaPeople::class);
    }

    public function boot(): void
    {
        // Changes to madrasa tables. They reach the shared database from here, the others with madrasa:migrate.
        $this->loadMigrationsFrom(database_path('migrations/madrasa'));

        if (! MadrasaDatabases::enabled()) {
            return;
        }

        foreach (self::PLATFORM_CONNECTIONS as $key) {
            config([$key => config($key) ?? config('database.default')]);
        }

        Event::listen([TransactionBeginning::class, TransactionCommitted::class, TransactionRolledBack::class],
            fn (ConnectionEvent $event) => app(MadrasaDatabases::class)->follow($event));

        $this->keepPeople();
        $this->keepNumbersAndCodes();
    }

    private function keepPeople(): void
    {
        $people = fn (): MadrasaPeople => app(MadrasaPeople::class);

        Event::listen($this->event('created', TenantMembership::class), fn (TenantMembership $membership) => $people()->joined($membership));
        Event::listen($this->event('updated', User::class), fn (User $person) => $people()->changed($person));
        Event::listen($this->event('deleting', User::class), function (User $person) use ($people): void {
            $people()->deleting($person);
        });
        Event::listen($this->event('deleted', User::class), fn (User $person) => $people()->deleted($person));
    }

    private function keepNumbersAndCodes(): void
    {
        foreach ([Student::class => ['status', 'deleted_at'], Branch::class => ['is_active']] as $model => $columns) {
            Event::listen([$this->event('saved', $model), $this->event('deleted', $model)], function (Model $record) use ($columns): void {
                $madrasa = app(TenantContext::class)->current();
                if ($madrasa !== null && app(MadrasaDatabases::class)->split()
                    && ($record->wasRecentlyCreated || $record->wasChanged($columns) || ! $record->exists)) {
                    PlatformDatabase::connection()->afterCommit(fn () => app(MadrasaCounts::class)->refresh($madrasa));
                }
            });
        }

        foreach ([StudentCertificate::class, AttendanceQrCredential::class, OfflineAccessDevice::class] as $model) {
            Event::listen($this->event('saved', $model), fn (Model $record) => app(MadrasaCodes::class)->remember($record));
        }
    }

    /** @param  class-string<Model>  $model */
    private function event(string $name, string $model): string
    {
        return "eloquent.{$name}: {$model}";
    }
}
