<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;

/**
 * The list of people inside a madrasa's own database: the same ids as the
 * accounts, with names and contact details, so that records keep pointing at a
 * person and lists can be sorted by name. Never a password, a role or whether
 * someone may sign in: those are always read from the account itself.
 */
class MadrasaPeople
{
    public const COLUMNS = ['id', 'name', 'email', 'phone', 'avatar_path', 'created_at', 'updated_at'];

    /** @var array<int, list<int>> Madrasas of accounts that are being deleted, by account. */
    private array $leaving = [];

    public function __construct(private readonly MadrasaDatabases $databases) {}

    /** Someone became a member. */
    public function joined(TenantMembership $membership): void
    {
        if (! MadrasaDatabases::enabled()) {
            return;
        }
        $madrasa = Tenant::query()->whereNotNull('database_state')->find($membership->tenant_id);
        if ($madrasa !== null) {
            $this->write($madrasa, (int) $membership->user_id);
        }
    }

    /** Someone's name or contact details changed. */
    public function changed(User $person): void
    {
        if (! MadrasaDatabases::enabled() || ! $person->wasChanged(array_diff(self::COLUMNS, ['created_at', 'updated_at']))) {
            return;
        }
        foreach ($this->madrasasOf($person->id) as $id) {
            $this->write(Tenant::query()->findOrFail($id), $person->id);
        }
    }

    /** The memberships go with the account, so the madrasas are noted before. */
    public function deleting(User $person): void
    {
        if (MadrasaDatabases::enabled()) {
            $this->leaving[$person->id] = $this->madrasasOf($person->id);
        }
    }

    /** What pointed at the person is emptied or deleted by the madrasa's own database, as in the shared one. */
    public function deleted(User $person): void
    {
        foreach ($this->leaving[$person->id] ?? [] as $id) {
            $madrasa = Tenant::query()->findOrFail($id);
            $this->now($madrasa, fn (Connection $own) => $own->table('users')->where('id', $person->id)->delete());
        }
        unset($this->leaving[$person->id]);
    }

    /**
     * Copies the given accounts, or all members and everyone already listed.
     *
     * @param  list<int>  $also  Accounts that are no members, but that records point at.
     * @return array{listed: int, removed: int}
     */
    public function refresh(Tenant $madrasa, Connection $own, array $also = []): array
    {
        $listed = $own->table('users')->pluck('id');
        $ids = PlatformDatabase::table('tenant_user')->where('tenant_id', $madrasa->id)->pluck('user_id')
            ->merge($listed)->merge($also)->map(fn (mixed $id): int => (int) $id)->unique()->values();
        $found = 0;

        foreach ($ids->chunk(500) as $some) {
            $rows = $this->rows($some);
            $found += count($rows);
            $own->table('users')->upsert($rows, ['id'], array_values(array_diff(self::COLUMNS, ['id'])));
        }

        // Deleted accounts of former members.
        $gone = $listed->map(fn (mixed $id): int => (int) $id)->diff(
            $ids->chunk(500)->flatMap(fn (Collection $some) => PlatformDatabase::table('users')->whereIn('id', $some)->pluck('id'))->map(fn (mixed $id): int => (int) $id),
        );
        foreach ($gone as $id) {
            $own->table('users')->where('id', $id)->delete();
        }

        return ['listed' => $found, 'removed' => $gone->count()];
    }

    /** @return list<int> Madrasas with a database of their own that this account belongs to. */
    private function madrasasOf(int $person): array
    {
        return array_values(PlatformDatabase::table('tenant_user')->join('tenants', 'tenants.id', '=', 'tenant_user.tenant_id')
            ->where('tenant_user.user_id', $person)->where('tenants.database_state', MadrasaDatabases::OWN)
            ->pluck('tenants.id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    private function write(Tenant $madrasa, int $person): void
    {
        $this->now($madrasa, fn (Connection $own) => $own->table('users')
            ->upsert($this->rows(collect([$person])), ['id'], array_values(array_diff(self::COLUMNS, ['id']))));
    }

    /**
     * In the active madrasa at once, because its records may point at the person
     * in the same transaction. In another one only when the account is saved.
     *
     * @param  callable(Connection): mixed  $change
     */
    private function now(Tenant $madrasa, callable $change): void
    {
        $work = function () use ($madrasa, $change): void {
            // One that is still being made gets everyone when it is ready, which can be since a moment ago.
            if ($madrasa->refresh()->hasOwnDatabase()) {
                $change($this->databases->connection($madrasa) ?? throw new \LogicException('The madrasa has no database of its own.'));
            }
        };

        app(TenantContext::class)->current()?->is($madrasa)
            ? $work()
            : PlatformDatabase::connection()->afterCommit($work);
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $ids): array
    {
        return array_values(PlatformDatabase::table('users')->whereIn('id', $ids)->get(self::COLUMNS)
            ->map(fn (object $row): array => (array) $row)->all());
    }
}
