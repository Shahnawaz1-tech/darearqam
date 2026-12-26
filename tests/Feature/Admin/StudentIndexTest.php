<?php

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('admin student index includes dynamic class counts including inactive classes', function () {
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Student Index Madrasa']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $class = MadrasaClass::create([
        'name' => 'Hifz',
        'type' => 'hifz',
        'session' => '2026',
        'is_active' => true,
    ]);
    MadrasaClass::create([
        'name' => 'Inactive Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => false,
    ]);
    Student::create([
        'class_id' => $class->id,
        'name' => 'Active Student',
        'status' => 'active',
    ]);
    Student::create([
        'class_id' => $class->id,
        'name' => 'Former Student',
        'status' => 'inactive',
    ]);

    $foreignTenant = Tenant::create(['name' => 'Another Student Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$foreignTenant]), $foreignTenant);
    $foreignClass = MadrasaClass::create([
        'name' => 'A Foreign Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    Student::create([
        'class_id' => $foreignClass->id,
        'name' => 'Foreign Student',
        'status' => 'active',
    ]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/students')
            ->where('overview.total_students', 2)
            ->where('overview.active_students', 1)
            ->where('classes.0.name', 'Hifz')
            ->where('classes.0.students_count', 2)
            ->where('classes.0.active_students_count', 1)
            ->where('classes.1.name', 'Inactive Class')
            ->where('classes.1.is_active', false)
            ->where('classes.1.students_count', 0)
        );
});

test('student search remains constrained to the selected class', function () {
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Student Filter Madrasa']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $selectedClass = MadrasaClass::create([
        'name' => 'Selected Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    $otherClass = MadrasaClass::create([
        'name' => 'Other Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    Student::create([
        'class_id' => $selectedClass->id,
        'name' => 'Student in selected class',
        'status' => 'active',
    ]);
    Student::create([
        'class_id' => $otherClass->id,
        'name' => 'Needle match in another class',
        'status' => 'active',
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.index', [
            'class_id' => $selectedClass->id,
            'search' => 'Needle',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('students.total', 0)
            ->has('students.data', 0)
        );
});

/*
 * The photo beside a student's name: the newest one, from the portal or from
 * the office.
 */
test('a photo uploaded in the student portal is shown in the office list', function () {
    Storage::fake('public');
    $madrasa = Tenant::create(['name' => 'Photo Madrasa']);
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $pupil = member($madrasa, Tenant::ROLE_STUDENT);
    $student = owned($madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'user_id' => $pupil->id]);
    $photoInList = fn (): ?string => openAs($owner, $madrasa)->get(route('admin.students.index'))->assertOk()
        ->inertiaProps('students.data.0.photo_url');

    expect($photoInList())->toBeNull();

    openAs($pupil, $madrasa)
        ->post(route('student.profile.photo.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 400, 400)])
        ->assertSessionHasNoErrors();
    $path = $pupil->fresh()->avatar_path;
    Storage::disk('public')->assertExists($path);

    expect($photoInList())->toBe("/storage/{$path}");

    // The office photo is there for a student who has none of their own.
    $student->forceFill(['photo' => "tenants/{$madrasa->id}/students/photos/office.jpg"])->save();
    expect($photoInList())->toBe("/storage/{$path}");

    openAs($pupil, $madrasa)->delete(route('student.profile.photo.destroy'))->assertSessionHasNoErrors();
    expect($photoInList())->toBe($student->fresh()->photoUrl())->toStartWith(route('student-files.students.photo', $student));
});

test('a student without a login shows the office photo, and never a photo of another student', function () {
    $madrasa = Tenant::create(['name' => 'Mixed Photo Madrasa']);
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $pupil = member($madrasa, Tenant::ROLE_STUDENT);
    $pupil->forceFill(['avatar_path' => 'avatars/own.jpg'])->save();
    owned($madrasa, Student::class, ['name' => 'A own', 'status' => 'active', 'user_id' => $pupil->id]);
    $office = owned($madrasa, Student::class, ['name' => 'B office', 'status' => 'active', 'photo' => "tenants/{$madrasa->id}/students/photos/b.jpg"]);
    owned($madrasa, Student::class, ['name' => 'C none', 'status' => 'active']);

    openAs($owner, $madrasa)->get(route('admin.students.index', ['sort' => 'name']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('students.data', 3)
            ->where('students.data.0.photo_url', '/storage/avatars/own.jpg')
            ->where('students.data.1.photo_url', $office->photoUrl())
            ->where('students.data.2.photo_url', null)
            // The path on the disk stays on the server.
            ->missing('students.data.0.user')
        );
});

test('every status the list offers can be used as a filter', function (string $status) {
    $madrasa = Tenant::create(['name' => 'Status Madrasa']);
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    owned($madrasa, Student::class, ['name' => 'Wanted', 'status' => $status]);
    owned($madrasa, Student::class, ['name' => 'Someone else', 'status' => $status === 'active' ? 'inactive' : 'active']);

    openAs($owner, $madrasa)->get(route('admin.students.index', ['status' => $status]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('students.total', 1)
            ->where('students.data.0.name', 'Wanted')
        );
})->with(['active', 'pending_admission', 'inactive', 'suspended', 'transferred', 'graduated', 'dropped', 'withdrawn']);
