<?php

use App\Models\MadrasaClass;
use App\Models\OfflineAccessDevice;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('offline attendance sync is authorized, idempotent, and preserves existing attendance', function () {
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Offline Attendance School']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $class = MadrasaClass::create([
        'tenant_id' => $tenant->id,
        'name' => 'Offline Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    DB::table('teacher_class')->insert([
        'tenant_id' => $tenant->id,
        'user_id' => $teacher->id,
        'class_id' => $class->id,
        'course_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $student = Student::create([
        'tenant_id' => $tenant->id,
        'class_id' => $class->id,
        'name' => 'Offline Student',
        'roll_number' => 'OFF-01',
        'status' => 'active',
    ]);

    $deviceToken = Str::random(64);
    OfflineAccessDevice::create([
        'tenant_id' => $tenant->id,
        'user_id' => $teacher->id,
        'device_uuid' => (string) Str::uuid(),
        'secret_hash' => hash('sha256', $deviceToken),
        'class_ids' => [$class->id],
        'expires_at' => now()->addDay(),
    ]);

    $operationId = (string) Str::uuid();
    $operation = [
        'operation_id' => $operationId,
        'student_id' => $student->id,
        'class_id' => $class->id,
        'date' => now($tenant->timezone ?: 'Asia/Karachi')->toDateString(),
        'session' => 'morning',
        'status' => 'present',
        'client_recorded_at' => now()->toIso8601String(),
    ];

    $this->postJson('/api/offline/sync', ['device_token' => $deviceToken, 'operations' => [$operation]])
        ->assertOk()
        ->assertJsonPath('results.0.operationId', $operationId)
        ->assertJsonPath('results.0.status', 'accepted');

    // Replaying the same operation returns the original result without a second write.
    $this->postJson('/api/offline/sync', ['device_token' => $deviceToken, 'operations' => [$operation]])
        ->assertOk()->assertJsonPath('results.0.status', 'accepted');

    $this->assertDatabaseCount('attendances', 1);
    $this->assertDatabaseCount('student_attendance_histories', 1);

    // A different offline operation cannot overwrite the first recorded session.
    $operation['operation_id'] = (string) Str::uuid();
    $operation['status'] = 'late';
    $this->postJson('/api/offline/sync', ['device_token' => $deviceToken, 'operations' => [$operation]])
        ->assertOk()->assertJsonPath('results.0.status', 'conflict');

    $this->assertDatabaseHas('attendances', [
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'class_id' => $class->id,
        'status' => 'present',
        'session' => 'morning',
    ]);
});

/** A madrasa with one class, one student and a teacher's enrolled device. */
function offlineFixture(string $name): array
{
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => $name]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $class = MadrasaClass::create(['name' => "$name Class", 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $class->id]);
    $student = Student::create(['class_id' => $class->id, 'name' => "$name Student", 'status' => 'active']);
    $token = Str::random(64);
    OfflineAccessDevice::create([
        'tenant_id' => $tenant->id,
        'user_id' => $teacher->id,
        'device_uuid' => (string) Str::uuid(),
        'secret_hash' => hash('sha256', $token),
        'class_ids' => [$class->id],
        'expires_at' => now()->addDays(14),
    ]);
    $operation = [
        'operation_id' => (string) Str::uuid(),
        'student_id' => $student->id,
        'class_id' => $class->id,
        'date' => now($tenant->timezone ?: 'Asia/Karachi')->toDateString(),
        'session' => 'morning',
        'status' => 'present',
    ];

    return compact('tenant', 'teacher', 'class', 'student', 'token', 'operation');
}

test('offline sync finds the madrasa from the device and leaves no context behind', function () {
    $madrasa = offlineFixture('Own Madrasa');
    // The real API has no session, so nothing has chosen a madrasa yet.
    app(TenantContext::class)->initialize(new Collection, null);

    $this->postJson('/api/offline/sync', ['device_token' => $madrasa['token'], 'operations' => [$madrasa['operation']]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'accepted');

    $this->assertDatabaseHas('attendances', ['tenant_id' => $madrasa['tenant']->id, 'student_id' => $madrasa['student']->id, 'status' => 'present']);
    expect(app(TenantContext::class)->current())->toBeNull();
});

test('an offline device cannot write attendance into another madrasa', function () {
    $mine = offlineFixture('Device Madrasa');
    $other = offlineFixture('Other Madrasa');
    app(TenantContext::class)->initialize(new Collection, null);

    $this->postJson('/api/offline/sync', ['device_token' => $mine['token'], 'operations' => [$other['operation']]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'rejected');

    $this->assertDatabaseCount('attendances', 0);
});

test('the offline setup page opens for every role that can reach it', function (string $role) {
    $user = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Offline Setup Madrasa']);
    $tenant->users()->attach($user->id, ['role' => $role]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    MadrasaClass::create(['name' => 'Setup Class', 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    $adminRole = in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true);

    $this->actingAs($user)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('offline.setup'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('offline/setup')->has('classes', $adminRole ? 1 : 0));
})->with([Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT]);

test('offline mode is not offered to a role that cannot open it', function () {
    $operator = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Operator Madrasa']);
    $tenant->users()->attach($operator->id, ['role' => Tenant::ROLE_COMPUTER_OPERATOR]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($operator)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('operator.syllabus.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.can', fn ($can) => $can['offline.prepare'] === false));
});

test('a student cannot mark themselves present through offline sync', function () {
    $madrasa = offlineFixture('Self Check-in Madrasa');
    $pupil = User::factory()->create();
    $madrasa['tenant']->users()->attach($pupil->id, ['role' => Tenant::ROLE_STUDENT]);
    $madrasa['student']->update(['user_id' => $pupil->id]);
    OfflineAccessDevice::query()->update(['user_id' => $pupil->id]);
    app(TenantContext::class)->initialize(new Collection, null);

    $this->postJson('/api/offline/sync', ['device_token' => $madrasa['token'], 'operations' => [$madrasa['operation']]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'rejected');

    $this->assertDatabaseCount('attendances', 0);
});
