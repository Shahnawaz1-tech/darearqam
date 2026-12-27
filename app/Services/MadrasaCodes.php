<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Illuminate\Database\Eloquent\Model;

/**
 * Finds the madrasa of a printed code or an enrolled device, for links that open
 * without a sign-in. It only says where to look: whether the code is still good
 * is decided by that madrasa's own records.
 */
class MadrasaCodes
{
    public const CERTIFICATE = 'certificate';

    public const CARD = 'card';

    public const DEVICE = 'device';

    /** Table, column, and whether the column holds the code itself or its hash. */
    private const PLACES = [
        self::CERTIFICATE => ['student_certificates', 'verification_token', false],
        self::CARD => ['attendance_qr_credentials', 'token_hash', true],
        self::DEVICE => ['offline_access_devices', 'secret_hash', true],
    ];

    public function __construct(private readonly MadrasaDatabases $databases) {}

    /** @param  key-of<self::PLACES>  $kind */
    public function madrasa(string $kind, string $code): ?Tenant
    {
        [$table, $column, $hashed] = self::PLACES[$kind];
        $hash = hash('sha256', $code);

        $id = MadrasaDatabases::enabled()
            ? PlatformDatabase::table('madrasa_codes')->where(['kind' => $kind, 'code_hash' => $hash])->value('tenant_id')
            : null;
        $id ??= PlatformDatabase::table($table)->where($column, $hashed ? $hash : $code)->value('tenant_id');

        return $id === null ? null : Tenant::query()->find((int) $id);
    }

    /** Called when a code is saved. The shared database can be searched itself, so it needs no list. */
    public function remember(Model $record): void
    {
        if (! $this->databases->split()) {
            return;
        }

        foreach (self::PLACES as $kind => [$table, $column, $hashed]) {
            if ($record->getTable() === $table && ($record->wasRecentlyCreated || $record->wasChanged($column))) {
                // Not the original value: at this moment that is still the one from before.
                $code = (string) $record->getAttributes()[$column];
                $this->write([$this->row($kind, $hashed ? $code : hash('sha256', $code), (int) $record->getAttribute('tenant_id'))]);
            }
        }
    }

    /** All codes of a madrasa with a database of its own. */
    public function collect(Tenant $madrasa): int
    {
        $own = $this->databases->connection($madrasa);
        $total = 0;

        foreach ($own === null ? [] : self::PLACES as $kind => [$table, $column, $hashed]) {
            $own->table($table)->select(['id', $column])->orderBy('id')->chunkById(500, function ($records) use ($kind, $column, $hashed, $madrasa, &$total): void {
                $this->write($records->map(fn (object $record): array => $this->row(
                    $kind, $hashed ? (string) $record->{$column} : hash('sha256', (string) $record->{$column}), $madrasa->id,
                ))->all());
                $total += $records->count();
            });
        }

        return $total;
    }

    /** @return array<string, mixed> */
    private function row(string $kind, string $hash, int $madrasaId): array
    {
        return ['kind' => $kind, 'code_hash' => $hash, 'tenant_id' => $madrasaId, 'created_at' => now(), 'updated_at' => now()];
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function write(array $rows): void
    {
        PlatformDatabase::table('madrasa_codes')->upsert($rows, ['kind', 'code_hash'], ['tenant_id', 'updated_at']);
    }
}
