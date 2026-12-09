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
