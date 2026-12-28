<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('madrasas that already work get one line of history each, and nothing about them changes', function () {
    // A database of its own, see SyllabusUpgradeTest.
    config(['database.connections.upgrade' => [...config('database.connections.sqlite'), 'database' => ':memory:', 'foreign_key_constraints' => true]]);
    $this->usual = DB::getDefaultConnection();
    DB::setDefaultConnection('upgrade');
    Artisan::call('migrate', ['--force' => true]);
    $steps = count(array_filter([...glob(database_path('migrations/*.php')), ...glob(database_path('migrations/madrasa/*.php'))], fn (string $file): bool => basename($file, '.php') >= '2028_01_06_000001_add_subscriptions'));
    $rollback = ['--step' => $steps, '--force' => true];
    Artisan::call('migrate:rollback', $rollback);
    expect(Schema::hasTable('subscriptions'))->toBeFalse()->and(Schema::hasColumn('plans', 'yearly_price'))->toBeFalse();

    $plan = DB::table('plans')->insertGetId(['name' => 'Basic', 'student_limit' => 100, 'monthly_price' => 2000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $madrasa = fn (string $name, array $data): int => DB::table('tenants')->insertGetId(['name' => $name, 'status' => 'active', 'created_at' => '2026-10-01 08:00:00', 'updated_at' => now(), ...$data]);
    $paying = $madrasa('Paying', ['plan_id' => $plan, 'access_ends_on' => '2027-06-30', 'approved_at' => '2026-10-05 20:30:00']);
    $trial = $madrasa('Trial', ['is_trial' => true, 'access_ends_on' => '2026-10-31', 'approved_at' => '2026-10-02 08:00:00']);
    $free = $madrasa('Free', ['status' => 'suspended']);
    $odd = $madrasa('Ended before it began', ['access_ends_on' => '2026-01-01']);
    $gone = $madrasa('Gone', ['status' => 'deleted', 'status_before_deletion' => 'active']);
    $madrasa('Waiting', ['status' => 'pending']);
    $madrasa('Turned down', ['status' => 'rejected']);
    $before = [DB::table('tenants')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all(), (array) DB::table('plans')->first()];

    Artisan::call('migrate', ['--force' => true]);

    $line = fn (int $id): array => array_values((array) DB::table('subscriptions')->where('tenant_id', $id)->select('plan_id', 'plan_name', 'is_trial', 'billing', 'price', 'starts_on', 'ends_on', 'state', 'created_by_name')->sole());
    expect(DB::table('subscriptions')->count())->toBe(5)
        // Approved after midnight in Pakistan, so it began on the next day there.
        ->and($line($paying))->toEqual([$plan, 'Basic', 0, 'monthly', 2000, '2026-10-06', '2027-06-30', 'running', null])
        ->and($line($trial))->toEqual([null, null, 1, null, null, '2026-10-02', '2026-10-31', 'running', null])
        ->and($line($free))->toEqual([null, null, 0, null, null, '2026-10-01', null, 'running', null])
        ->and($line($odd))->toEqual([null, null, 0, null, null, '2026-01-01', '2026-01-01', 'running', null])
        ->and($line($gone))->toEqual([null, null, 0, null, null, '2026-10-01', null, 'running', null]);
    $old = fn (object $row, array $new): array => collect((array) $row)->except($new)->all();
    expect([DB::table('tenants')->orderBy('id')->get()->map(fn ($row): array => $old($row, ['staff_limit_override', 'branch_limit_override', 'database_state', 'database_name', 'database_note', 'database_since', 'students_count', 'branches_count', 'storage_limit_override', 'storage_bytes', 'storage_counted_at', 'whatsapp_settings']))->all(), $old(DB::table('plans')->first(), ['yearly_price', 'staff_limit', 'branch_limit', 'storage_limit'])])->toBe($before);

    Artisan::call('migrate:rollback', $rollback);
    expect(Schema::hasTable('subscriptions'))->toBeFalse()
        ->and([DB::table('tenants')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all(), (array) DB::table('plans')->first()])->toBe($before);
})->after(function () {
    DB::setDefaultConnection($this->usual);
    DB::purge('upgrade');
});
