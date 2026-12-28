<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Syllabus\SyllabusBuilder;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the syllabus tables are added beside the old records, and can be taken away again', function () {
    // A database of its own: the tests' one is inside a transaction, where
    // SQLite cannot rebuild a table without touching the rows that point to it.
    config(['database.connections.upgrade' => [...config('database.connections.sqlite'), 'database' => ':memory:', 'foreign_key_constraints' => true]]);
    $this->usual = DB::getDefaultConnection();
    DB::setDefaultConnection('upgrade');
    Artisan::call('migrate', ['--force' => true]);
    // Later migrations build on this one, so they go first.
    $steps = count(array_filter([...glob(database_path('migrations/*.php')), ...glob(database_path('migrations/madrasa/*.php'))], fn (string $file): bool => basename($file, '.php') >= '2028_01_02_000001_create_syllabus_progress_tables'));
    $rollback = ['--step' => $steps, '--force' => true];
    Artisan::call('migrate:rollback', $rollback);
    $new = ['syllabus_programs', 'syllabi', 'syllabus_versions', 'syllabus_items', 'syllabus_assignments', 'teaching_entries', 'lesson_plans', 'teaching_holidays', 'syllabus_audits', 'syllabus_alerts'];
    foreach ($new as $table) {
        expect(Schema::hasTable($table))->toBeFalse($table);
    }
    expect(Schema::hasColumn('tenants', 'syllabus_settings'))->toBeFalse();

    // A madrasa that already works, with the term targets of the older feature.
    $madrasa = Tenant::create(['name' => 'Old Madrasa']);
    $owner = User::factory()->create();
    $madrasa->users()->attach($owner, ['role' => Tenant::ROLE_OWNER]);
    $times = ['tenant_id' => $madrasa->id, 'created_at' => now(), 'updated_at' => now()];
    $class = DB::table('classes')->insertGetId(['name' => 'Oola', 'session' => '2026', 'is_active' => true, ...$times]);
    $subject = DB::table('subjects')->insertGetId(['class_id' => $class, 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40, ...$times]);
    $session = DB::table('academic_sessions')->insertGetId(['name' => '2026-27', 'code' => '2026', 'starts_at' => '2026-04-01', 'ends_at' => '2027-03-31', 'is_active' => true, ...$times]);
    $target = DB::table('syllabus_targets')->insertGetId(['academic_year_id' => $session, 'term' => 'first', 'class_id' => $class, 'subject_id' => $subject, 'from_unit' => 'Wudu', 'to_unit' => 'Salah', ...$times]);
    $before = [(array) DB::table('tenants')->first(), (array) DB::table('syllabus_targets')->find($target), DB::table('classes')->count(), DB::table('subjects')->count()];

    Artisan::call('migrate', ['--force' => true]);
    foreach ($new as $table) {
        expect(Schema::hasTable($table))->toBeTrue($table)->and(DB::table($table)->count())->toBe(0);
    }
    $madrasaNow = (array) DB::table('tenants')->first();
    expect($madrasaNow)->toHaveKey('syllabus_settings', null);
    // Attendance settings came later and are empty for a madrasa that already works.
    expect($madrasaNow)->toHaveKey('attendance_settings', null);
    unset($madrasaNow['syllabus_settings'], $madrasaNow['attendance_settings']);
    // So did what the platform writes down about a madrasa.
    foreach (['registration_number', 'whatsapp', 'country', 'deleted_at', 'status_before_deletion', 'staff_limit_override', 'branch_limit_override', 'database_state', 'database_name', 'database_note', 'database_since', 'students_count', 'branches_count', 'storage_limit_override', 'storage_bytes', 'storage_counted_at', 'whatsapp_settings'] as $column) {
        expect($madrasaNow)->toHaveKey($column, null);
        unset($madrasaNow[$column]);
    }
    expect([$madrasaNow, (array) DB::table('syllabus_targets')->find($target), DB::table('classes')->count(), DB::table('subjects')->count()])->toBe($before);

    // The new tables work, and leaving again touches nothing else.
    app(TenantContext::class)->initialize(new Collection([$madrasa]), $madrasa);
    app(SyllabusBuilder::class)->create(['title' => 'Fiqh', 'program' => 'general', 'academic_session_id' => $session], null, false, $owner);
    expect(DB::table('syllabi')->count())->toBe(1);
    Artisan::call('migrate:rollback', $rollback);
    expect(Schema::hasTable('syllabi'))->toBeFalse()->and((array) DB::table('syllabus_targets')->find($target))->toBe($before[1]);
})->after(function () {
    DB::setDefaultConnection($this->usual);
    DB::purge('upgrade');
});
