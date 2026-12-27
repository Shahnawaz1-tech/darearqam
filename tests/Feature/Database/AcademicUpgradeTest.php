<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\ClassAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('a madrasa that already works keeps its records and its teachers after the upgrade', function () {
    // A database of its own: the tests' one is inside a transaction, where
    // SQLite cannot rebuild a table without touching the rows that point to it.
    config(['database.connections.upgrade' => [...config('database.connections.sqlite'), 'database' => ':memory:', 'foreign_key_constraints' => true]]);
    $this->usual = DB::getDefaultConnection();
    DB::setDefaultConnection('upgrade');
    Artisan::call('migrate', ['--force' => true]);
    $name = '2028_01_01_000001_extend_academic_management';
    // Later migrations build on this one, so they go first.
    $steps = count(array_filter([...glob(database_path('migrations/*.php')), ...glob(database_path('migrations/madrasa/*.php'))], fn (string $file): bool => basename($file, '.php') >= $name));
    Artisan::call('migrate:rollback', ['--step' => $steps, '--force' => true]);
    expect(Schema::hasTable('teacher_assignments'))->toBeFalse()->and(Schema::hasColumn('classes', 'class_teacher_id'))->toBeFalse();

    // Records as the older version wrote them.
    $madrasa = Tenant::create(['name' => 'Old Madrasa']);
    [$head, $reader, $guest, $gone] = User::factory()->count(4)->create()->all();
    foreach ([$head, $reader, $guest] as $teacher) {
        $madrasa->users()->attach($teacher, ['role' => Tenant::ROLE_STAFF]);
    }
    $times = ['tenant_id' => $madrasa->id, 'created_at' => now(), 'updated_at' => now()];
    $class = DB::table('classes')->insertGetId(['name' => 'Oola', 'session' => '2026', 'is_active' => true, ...$times]);
    $second = DB::table('classes')->insertGetId(['name' => 'Saniya', 'session' => '2026', 'is_active' => true, ...$times]);
    $section = DB::table('student_sections')->insertGetId(['class_id' => $class, 'name' => 'A', 'teacher_id' => $head->id, 'is_active' => true, ...$times]);
    DB::table('student_sections')->insert(['class_id' => $class, 'name' => 'B', 'teacher_id' => $gone->id, 'is_active' => true, ...$times]);
    $subject = DB::table('subjects')->insertGetId(['class_id' => $class, 'name' => 'Fiqh', 'teacher_id' => $reader->id, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40, ...$times]);
    foreach ([$class, $second] as $id) {
        DB::table('class_subject')->insert(['class_id' => $id, 'subject_id' => $subject, ...$times]);
    }
    DB::table('teacher_class')->insert(['user_id' => $guest->id, 'class_id' => $class, ...$times]);
    $student = DB::table('students')->insertGetId(['name' => 'Bilal', 'status' => 'active', 'class_id' => $class, 'section_id' => $section, ...$times]);
    DB::table('student_enrollments')->insert(['student_id' => $student, 'class_id' => $class, 'section_id' => null, 'academic_year' => '2026', 'started_at' => '2026-04-01', 'status' => 'active', ...$times]);

    Artisan::call('migrate', ['--force' => true]);
    expect(Schema::hasTable('teacher_assignments'))->toBeTrue();

    $roles = DB::table('teacher_assignments')->orderBy('role')->orderBy('class_id')->get()
        ->map(fn (object $row): array => [(int) $row->user_id, (int) $row->class_id, $row->role, $row->started_on, $row->ended_on])->all();
    expect($roles)->toBe([
        [$head->id, $class, 'section_teacher', null, null],
        [$reader->id, $class, 'subject_teacher', null, null],
        [$reader->id, $second, 'subject_teacher', null, null],
        [$guest->id, $class, 'teacher', null, null],
    ])
        // The open enrollment follows the section on the student's record.
        ->and((int) DB::table('student_enrollments')->value('section_id'))->toBe($section)
        ->and((bool) DB::table('subjects')->value('is_compulsory'))->toBeTrue()
        ->and(DB::table('teacher_class')->where('is_automatic', false)->pluck('user_id')->all())->toBe([$guest->id]);

    app(TenantContext::class)->initialize(new Collection([$madrasa]), $madrasa);
    expect(app(ClassAccess::class)->allows($head->fresh(), $class))->toBeTrue()
        ->and(app(ClassAccess::class)->allows($head->fresh(), $second))->toBeFalse();
})->after(function () {
    DB::setDefaultConnection($this->usual);
    DB::purge('upgrade');
});
