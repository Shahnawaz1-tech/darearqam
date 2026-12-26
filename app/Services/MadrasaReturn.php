<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Puts an erased madrasa back from its last backup, with the same numbers as
 * before. It comes back as "deleted": closed for everyone, until the platform's
 * owner restores it on its page.
 *
 * What someone else has taken since (an email, a web address, a domain) stays
 * theirs, and is reported.
 */
class MadrasaReturn
{
    /** @var list<string> */
    private array $left = [];

    public function __construct(
        private readonly MadrasaBackup $backup,
        private readonly MadrasaRows $rows,
        private readonly MadrasaDatabaseBuilder $builder,
        private readonly MadrasaPeople $people,
        private readonly MadrasaCodes $codes,
        private readonly MadrasaCounts $counts,
    ) {}

    /** @return list<string> What could not come back as it was. */
    public function run(string $folder): array
    {
        $this->left = [];
        $this->backup->verify($folder);
        $contents = $this->backup->contents($folder);
        $madrasa = Tenant::query()->where('status', Tenant::STATUS_ERASED)->find($contents['madrasa']['id'])
            ?? throw new RuntimeException('This madrasa is not erased, so there is nothing to bring back.');

        // In its own database it can have the same numbers as a neighbour in the shared one.
        if ($contents['own_database'] && ! MadrasaDatabases::enabled()) {
            throw new RuntimeException('This madrasa had a database of its own. Set MADRASA_OWN_DATABASES=true first; see docs/SEPARATE_DATABASES.md.');
        }
        $platform = PlatformDatabase::connection();
        $records = $platform;
        if ($contents['own_database']) {
            $name = $this->builder->nameFor($madrasa);
            $this->builder->clear($madrasa, $name);
            $records = $this->builder->build($madrasa, $name);
        }

        $freely = fn () => $records->getSchemaBuilder()->withoutForeignKeyConstraints(fn () => $platform->transaction(function () use ($madrasa, $platform, $records, $folder, $contents): void {
            $madrasa = MadrasaLifecycle::lock($madrasa, [Tenant::STATUS_ERASED]);
            $this->accounts($madrasa, $platform, $records, $folder);
            $this->platformRows($platform, $folder);
            $tables = array_reverse($this->rows->childrenFirst());
            foreach ($tables as $table) {
                $this->insert($records, $table, $folder);
                if (! $this->backup->same($records, $this->rows->in($records, $table, $madrasa), $table, $folder, known: true)) {
                    throw new RuntimeException("{$table}: what came back is not the same as the backup, so nothing was changed.");
                }
            }
            foreach ($this->backup->rows($folder, 'users') as $person) {
                // Before there were memberships an account named its branch itself.
                if ($person['branch_id'] !== null && $platform->table('branches')->where('id', $person['branch_id'])->exists()) {
                    $platform->table('users')->where('id', $person['id'])->whereNull('branch_id')->update(['branch_id' => $person['branch_id']]);
                }
            }
            $this->madrasa($madrasa, $platform, $folder, $contents['own_database']);
            PlatformAuditLog::record(null, 'brought_back', $folder, [], $madrasa);
        }));
        $platform->getSchemaBuilder()->withoutForeignKeyConstraints($freely);

        $madrasa->refresh();
        if ($madrasa->hasOwnDatabase()) {
            $this->people->refresh($madrasa, $records, $this->rows->people($records, $madrasa));
            $this->codes->collect($madrasa);
            $this->counts->refresh($madrasa);
        }
        foreach ($contents['files'] as $file) {
            if (! Storage::disk($file['disk'])->exists($file['path'])) {
                Storage::disk($file['disk'])->writeStream($file['path'], $this->backup->stream($folder, $file));
            }
        }

        return $this->left;
    }

    /** Accounts that were erased. Whoever still has one keeps it as it is now. */
    private function accounts(Tenant $madrasa, Connection $platform, Connection $records, string $folder): void
    {
        foreach ($this->backup->rows($folder, 'madrasas') as $old) {
            $platform->table('madrasas')->insertOrIgnore($old);
            $records->table('madrasas')->insertOrIgnore($old);
        }

        foreach ($this->backup->rows($folder, 'users') as $person) {
            if ($platform->table('users')->where('id', $person['id'])->exists()) {
                if ((int) $person['registration_tenant_id'] === $madrasa->id) {
                    $platform->table('users')->where('id', $person['id'])->whereNull('registration_tenant_id')->update(['registration_tenant_id' => $madrasa->id]);
                }

                continue;
            }
            if ($platform->table('users')->where('email', $person['email'])->exists()) {
                $this->left[] = "Account {$person['id']}: its email belongs to a newer account, so it came back without one.";
                $person['email'] = "account-{$person['id']}@brought-back.invalid";
            }
            foreach (['approved_by', 'rejected_by'] as $column) {
                $person[$column] = $this->account($platform, $person[$column]);
            }
            $platform->table('users')->insert([...$person, 'branch_id' => null]);
        }
    }

    private function platformRows(Connection $platform, string $folder): void
    {
        foreach (array_diff(MadrasaBackup::PLATFORM_ROWS, ['madrasa_codes']) as $table) {
            foreach ($this->backup->rows($folder, $table) as $row) {
                if ($table === 'tenant_domains' && $platform->table($table)->where('host', $row['host'])->exists()) {
                    $this->left[] = "The domain {$row['host']} belongs to another madrasa now.";

                    continue;
                }
                foreach (['invited_by', 'added_by', 'performed_by'] as $column) {
                    if (array_key_exists($column, $row)) {
                        $row[$column] = $this->account($platform, $row[$column]);
                    }
                }
                $platform->table($table)->insert($row);
            }
        }
    }

    private function insert(Connection $records, string $table, string $folder): void
    {
        $made = $this->rows->calculated($records, $table);
        foreach (collect($this->backup->rows($folder, $table))->chunk(200) as $some) {
            $records->table($table)->insert(array_values(array_map(fn (array $row): array => array_diff_key($row, $made), $some->all())));
        }
    }

    private function madrasa(Tenant $madrasa, Connection $platform, string $folder, bool $own): void
    {
        $row = (new Collection($this->backup->rows($folder, 'tenants')))->sole();
        foreach (['slug' => 'web address', 'registration_number' => 'registration number'] as $column => $what) {
            if ($row[$column] !== null && $platform->table('tenants')->where($column, $row[$column])->where('id', '!=', $madrasa->id)->exists()) {
                $this->left[] = "Its {$what} {$row[$column]} belongs to another madrasa now.";
                $row[$column] = null;
            }
        }
        if (! $platform->table('plans')->where('id', $row['plan_id'])->exists()) {
            $row['plan_id'] = null;
        }

        $platform->table('tenants')->where('id', $madrasa->id)->update([
            ...array_diff_key($row, ['id' => 0]),
            'applied_by_id' => $this->account($platform, $row['applied_by_id']),
            'status' => Tenant::STATUS_DELETED,
            'database_state' => $own ? MadrasaDatabases::OWN : null,
            'database_name' => $own ? $this->builder->nameFor($madrasa) : null,
            'database_since' => $own ? now() : null,
            'database_note' => null, 'students_count' => null, 'branches_count' => null,
        ]);
    }

    /** Null when the account is gone. */
    private function account(Connection $platform, ?int $id): ?int
    {
        return $id !== null && $platform->table('users')->where('id', $id)->exists() ? $id : null;
    }
}
