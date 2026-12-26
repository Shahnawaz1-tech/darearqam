<?php

namespace App\Services;

use App\Jobs\EraseMadrasa;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Erases a deleted madrasa for good, after its waiting time: its records, its
 * files, its own database, and the accounts that nobody else needs. What was paid
 * and the platform's own log stay, and so does the madrasa's name, because they
 * are about it.
 *
 * Everything in the shared database goes in one transaction, after a backup that
 * was read back and compared. Until that is saved nothing is lost, and a failure
 * leaves the madrasa deleted as before. After it, the rest can only be finished.
 */
class MadrasaEraser
{
    /** What is left of the madrasa itself. Everything else about it is emptied, also what is added later. */
    private const KEPT = [
        'id', 'name', 'city', 'country', 'timezone', 'prayer_method', 'status', 'approved_at', 'deleted_at',
        'created_at', 'updated_at', 'is_trial', 'website_enabled', 'admissions_open',
        // Emptied when that database is gone.
        'database_state', 'database_name',
    ];

    /** Work that has not finished after so many minutes was stopped, or never began. */
    private const LONG = 30;

    public function __construct(
        private readonly MadrasaBackup $backup,
        private readonly MadrasaRows $rows,
        private readonly MadrasaDatabaseBuilder $builder,
        private readonly MadrasaDatabases $databases,
    ) {}

    /** The first moment at which a deleted madrasa may be erased. */
    public static function possibleFrom(Tenant $madrasa): ?CarbonInterface
    {
        return $madrasa->deleted_at?->addDays((int) config('madrasa.deleted_keep_days'));
    }

    private static function waitingIsOver(Tenant $madrasa): bool
    {
        return self::possibleFrom($madrasa)?->isFuture() === false;
    }

    /** The decision. The work itself is done by the queue. */
    public function begin(Tenant $madrasa, User $actor, string $reason): void
    {
        if (PublicTenant::isConfigured($madrasa)) {
            throw ValidationException::withMessages(['action' => __('The website of this madrasa is the home page of this server, so it cannot be deleted. Change that in the server settings first.')]);
        }

        PlatformDatabase::connection()->transaction(function () use ($madrasa, $actor, $reason): void {
            $madrasa = MadrasaLifecycle::lock($madrasa, [Tenant::STATUS_DELETED]);
            if (! self::waitingIsOver($madrasa)) {
                throw ValidationException::withMessages(['action' => __('The waiting time of this madrasa is not over yet.')]);
            }

            $madrasa->forceFill(['status' => Tenant::STATUS_ERASING])->save();
            PlatformAuditLog::record($actor, 'erase_started', $reason, [], $madrasa);
            EraseMadrasa::dispatch($madrasa->id)->afterCommit();
        });
    }

    /** Goes on with one that stopped halfway. */
    public function again(Tenant $madrasa, User $actor): void
    {
        PlatformDatabase::connection()->transaction(function () use ($madrasa, $actor): void {
            $madrasa = MadrasaLifecycle::lock($madrasa, [Tenant::STATUS_ERASING]);
            if (! $this->busy($madrasa)) {
                PlatformAuditLog::record($actor, 'erase_retried', null, [], $madrasa);
                EraseMadrasa::dispatch($madrasa->id)->afterCommit();
            }
        });
    }

    /** Someone is working on it at this moment, as far as the log tells. */
    public function busy(Tenant $madrasa): bool
    {
        $last = $this->last($madrasa, ['erase_started', 'erase_retried', 'records_erased', 'erase_failed']);

        return $madrasa->status === Tenant::STATUS_ERASING && $last !== null && $last->action !== 'erase_failed'
            && $last->created_at?->isAfter(now()->subMinutes(self::LONG)) === true;
    }

    /**
     * For the owner's page: what can be done, or what became of it.
     *
     * @return array{state: 'waiting'|'possible'|'working'|'stopped'|'erased', failed: bool, backup: string|null}|null
     */
    public function overview(Tenant $madrasa): ?array
    {
        $state = match ($madrasa->status) {
            Tenant::STATUS_DELETED => self::waitingIsOver($madrasa) && ! PublicTenant::isConfigured($madrasa) ? 'possible' : 'waiting',
            Tenant::STATUS_ERASING => $this->busy($madrasa) ? 'working' : 'stopped',
            Tenant::STATUS_ERASED => 'erased',
            default => null,
        };

        return $state === null ? null : [
            'state' => $state,
            // It was tried and nothing was lost. An earlier try from before a restore does not count.
            'failed' => $state === 'possible' && $this->last($madrasa, ['deleted', 'erase_failed'])?->action === 'erase_failed',
            'backup' => in_array($state, ['stopped', 'erased'], true) ? $this->savedIn($madrasa) : null,
        ];
    }

    /** Called by the queue. Each step can be repeated. */
    public function run(Tenant $madrasa): void
    {
        $folder = $this->savedIn($madrasa);
        if ($folder === null) {
            $folder = $this->eraseRecords($madrasa);
        } else {
            // Files go in the next step, so their copies must still be there and whole.
            $this->backup->verify($folder);
        }
        $this->eraseFiles($madrasa, $folder);
        $this->builder->drop($madrasa);
        PlatformDatabase::table('tenants')->where('id', $madrasa->id)->update(['database_state' => null, 'database_name' => null]);
        $this->finish($madrasa);
    }

    /** After a failure. While no record was erased, the madrasa is simply deleted as before and can be restored. */
    public function stopped(int $madrasaId): void
    {
        PlatformDatabase::connection()->transaction(function () use ($madrasaId): void {
            $madrasa = Tenant::query()->where('status', Tenant::STATUS_ERASING)->lockForUpdate()->find($madrasaId);
            if ($madrasa === null) {
                return;
            }
            if ($this->savedIn($madrasa) === null) {
                $madrasa->forceFill(['status' => Tenant::STATUS_DELETED])->save();
            }
            PlatformAuditLog::record(null, 'erase_failed', null, [], $madrasa);
        });
    }

    /** The backup of the records that are erased already. Null: they are all still there. */
    private function savedIn(Tenant $madrasa): ?string
    {
        $last = $this->last($madrasa, ['erase_started', 'records_erased']);

        // It is written in the transaction that erases them, so one is never true without the other.
        return $last?->action === 'records_erased' ? $last->note : null;
    }

    /** @param list<string> $actions */
    private function last(Tenant $madrasa, array $actions): ?PlatformAuditLog
    {
        return PlatformAuditLog::query()->where('tenant_id', $madrasa->id)->whereIn('action', $actions)->latest('id')->first();
    }

    /** @return string the folder of the backup */
    private function eraseRecords(Tenant $madrasa): string
    {
        $platform = PlatformDatabase::connection();
        $records = $madrasa->hasOwnDatabase()
            ? $this->databases->connection($madrasa) ?? throw new RuntimeException('Its own database cannot be opened.')
            : $platform;
        $strangers = $this->strangers($madrasa);
        if ($strangers !== []) {
            throw new RuntimeException("Records of other madrasas hang on this one, so nothing was erased.\n".implode("\n", $strangers));
        }

        $folder = $this->backup->make($madrasa, $records);
        try {
            $platform->transaction(function () use ($madrasa, $platform, $records, $folder): void {
                $madrasa = MadrasaLifecycle::lock($madrasa, [Tenant::STATUS_ERASING]);
                if ($this->savedIn($madrasa) !== null) {
                    throw new RuntimeException('Another worker has erased the records in the meantime.');
                }
                $saved = $this->backup->contents($folder)['tables'];
                $others = $this->eraseRows($madrasa, $platform, $records === $platform ? $saved : null);
                foreach (MadrasaBackup::PLATFORM_ROWS as $table) {
                    $platform->table($table)->where('tenant_id', $madrasa->id)->delete();
                }
                $platform->table('notifications')->where('data->tenant_id', $madrasa->id)->delete();
                $this->eraseAccounts($madrasa, $platform, $folder);
                $this->eraseOldMadrasas($platform, $folder);
                $this->emptyMadrasa($madrasa, $platform);

                // Whatever the links between the tables did: nobody else may have lost a row.
                foreach ($others as $table => $expected) {
                    $found = $platform->table($table)->count();
                    if ($found !== $expected) {
                        throw new RuntimeException("{$table}: {$found} rows would be left instead of {$expected}, so nothing was erased.");
                    }
                }
                PlatformAuditLog::record(null, 'records_erased', $folder, [], $madrasa);
            });
        } catch (Throwable $exception) {
            $this->backup->remove($folder);

            throw $exception;
        }

        return $folder;
    }

    /**
     * Rows of another madrasa that point at a row of this one, and could go with it.
     *
     * @return list<string>
     */
    private function strangers(Tenant $madrasa): array
    {
        $platform = PlatformDatabase::connection();
        $found = [];
        foreach ($this->rows->links($platform) as [$table, $column, $parent]) {
            $total = $platform->table($table)
                ->whereIn("{$table}.{$column}", $this->rows->shared($parent, $madrasa)->select("{$parent}.id"))
                ->whereNotIn("{$table}.id", $this->rows->shared($table, $madrasa)->select("{$table}.id"))->count();
            if ($total > 0) {
                $found[] = "{$table}.{$column}: {$total} rows point at {$parent}";
            }
        }

        return $found;
    }

    /**
     * Its rows in the shared database. A madrasa with a database of its own has
     * old ones there, from before it moved.
     *
     * @param  array<string, array{rows: int, sha256: string}>|null  $saved
     * @return array<string, int> how many rows of other madrasas each table has
     */
    private function eraseRows(Tenant $madrasa, Connection $platform, ?array $saved): array
    {
        $tables = $this->rows->childrenFirst();
        $others = [];
        foreach ($tables as $table) {
            $own = $this->rows->shared($table, $madrasa)->count();
            if ($saved !== null && $own !== $saved[$table]['rows']) {
                throw new RuntimeException("{$table}: changed since the backup, so nothing was erased.");
            }
            $others[$table] = $platform->table($table)->count() - $own;
        }
        foreach ($tables as $table) {
            $this->rows->shared($table, $madrasa)->delete();
        }

        return $others;
    }

    /** The accounts of its people, unless someone else needs them. */
    private function eraseAccounts(Tenant $madrasa, Connection $platform, string $folder): void
    {
        foreach (collect($this->backup->rows($folder, 'users'))->chunk(500) as $some) {
            $people = $some->pluck('id')->map(fn (mixed $id): int => (int) $id);
            foreach ($people->diff($this->neededElsewhere($madrasa, $platform, $people))->chunk(500) as $ids) {
                $platform->table('notifications')->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $ids)->delete();
                $platform->table('sessions')->whereIn('user_id', $ids)->delete();
                $platform->table('password_reset_tokens')->whereIn('email', $platform->table('users')->whereIn('id', $ids)->select('email'))->delete();
                $platform->table('users')->whereIn('id', $ids)->delete();
            }
        }
        $platform->table('users')->where('registration_tenant_id', $madrasa->id)->update(['registration_tenant_id' => null]);
    }

    /**
     * People who work on the platform, belong to another madrasa or apply for one,
     * are invited by one, or are named in its records. Asked after this madrasa's
     * own rows are gone, so whatever still names them is somebody else's.
     *
     * @param  Collection<int, int>  $people
     * @return Collection<int, int>
     */
    private function neededElsewhere(Tenant $madrasa, Connection $platform, Collection $people): Collection
    {
        $needed = $platform->table('users')->whereIn('id', $people)->where(fn ($query) => $query
            ->where('is_platform_admin', true)->orWhereNotNull('platform_role')
            ->orWhere(fn ($other) => $other->whereNotNull('registration_tenant_id')->where('registration_tenant_id', '!=', $madrasa->id))
            ->orWhereIn('email', $platform->table('tenant_invitations')->whereNull('accepted_at')->whereNull('declined_at')->select('email'))
        )->pluck('id')
            ->merge($platform->table('tenant_user')->whereIn('user_id', $people)->pluck('user_id'))
            ->merge($platform->table('tenants')->where('id', '!=', $madrasa->id)->whereIn('applied_by_id', $people)->pluck('applied_by_id'));

        foreach ($this->rows->links($platform, ['users']) as [$table, $column]) {
            $needed = $needed->merge($platform->table($table)->whereIn($column, $people)->distinct()->pluck($column));
        }
        foreach (Tenant::query()->where('database_state', MadrasaDatabases::OWN)->whereKeyNot($madrasa->id)->get() as $other) {
            $own = $this->databases->connection($other) ?? throw new RuntimeException('The database of another madrasa cannot be opened.');
            $needed = $needed->merge($own->table('users')->whereIn('id', $people)->pluck('id'));
        }

        return $needed->map(fn (mixed $id): int => (int) $id)->unique()->values();
    }

    /** Rows from before there were tenants, that only this madrasa's branches used. */
    private function eraseOldMadrasas(Connection $platform, string $folder): void
    {
        foreach ($this->backup->rows($folder, 'madrasas') as $old) {
            $used = $platform->table('users')->where('madrasa_id', $old['id'])->exists();
            foreach ($this->rows->links($platform, ['madrasas']) as [$table, $column]) {
                $used = $used || $platform->table($table)->where($column, $old['id'])->exists();
            }
            if (! $used) {
                $platform->table('madrasas')->where('id', $old['id'])->delete();
            }
        }
    }

    /** Its web address and registration number become free for others. */
    private function emptyMadrasa(Tenant $madrasa, Connection $platform): void
    {
        $platform->table('tenants')->where('id', $madrasa->id)->update([
            ...array_fill_keys(array_diff($platform->getSchemaBuilder()->getColumnListing('tenants'), self::KEPT), null),
            'is_trial' => false, 'website_enabled' => false, 'admissions_open' => false, 'updated_at' => now(),
        ]);
    }

    private function eraseFiles(Tenant $madrasa, string $folder): void
    {
        $saved = $this->backup->contents($folder)['files'];
        foreach (['private', 'public'] as $name) {
            $copied = array_column(array_filter($saved, fn (array $file): bool => $file['disk'] === $name), 'path');
            $files = $this->backup->files($name, $madrasa);
            if (array_diff($files, $copied) !== []) {
                throw new RuntimeException("Files on the {$name} disk are newer than the backup, so no file there was erased.");
            }
            Storage::disk($name)->delete($files);
            $this->backup->removeFolders($name, $madrasa);
        }

        // The photo of someone whose account is still there stays too.
        foreach (collect($this->backup->rows($folder, 'users'))->filter(fn (array $person): bool => MadrasaBackup::isPhoto($person['avatar_path']))->chunk(500) as $some) {
            $photos = $some->pluck('avatar_path')->diff(PlatformDatabase::table('users')->whereIn('avatar_path', $some->pluck('avatar_path'))->pluck('avatar_path'));
            Storage::disk('public')->delete($photos->values()->all());
        }
    }

    private function finish(Tenant $madrasa): void
    {
        foreach ($this->builder->tables() as $table) {
            if ($this->rows->shared($table, $madrasa)->exists()) {
                throw new RuntimeException("{$table}: something of the madrasa is there again.");
            }
        }
        if ([...$this->backup->files('private', $madrasa), ...$this->backup->files('public', $madrasa)] !== []) {
            throw new RuntimeException('Some files of the madrasa could not be erased.');
        }

        PlatformDatabase::connection()->transaction(function () use ($madrasa): void {
            $madrasa = MadrasaLifecycle::lock($madrasa, [Tenant::STATUS_ERASING]);
            $madrasa->forceFill(['status' => Tenant::STATUS_ERASED])->save();
            PlatformAuditLog::record(null, 'erased', null, [], $madrasa);
        });
    }
}
