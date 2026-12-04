<?php

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

function academicManagementTenant(User $user): Tenant
{
    $tenant = Tenant::create(['name' => 'Academic Management Madrasa']);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

test('admin can create and designate one current academic session', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.academic-sessions.store'), [
            'name' => '2026-2027',
            'code' => '2026-2027',
            'starts_at' => '2026-08-01',
            'ends_at' => '2027-07-31',
            'is_active' => true,
            'is_current' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $session = AcademicSession::where('code', '2026-2027')->firstOrFail();
    expect($session->is_current)->toBeTrue();
});

test('admin can assign subjects and teachers to a class', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026-2027',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Darja Awla',
        'type' => 'general',
        'session' => '2026-2027',
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);
    $subject = Subject::create([
        'class_id' => $class->id,
        'name' => 'Quran',
        'code' => 'QUR',
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);
    $teacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.classes.update', $class), [
            'name' => 'Darja Awla',
            'type' => 'general',
            'academic_session_id' => $session->id,
            'is_active' => true,
            'subject_ids' => [$subject->id],
            'teacher_ids' => [$teacher->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(DB::table('class_subject')
        ->where('tenant_id', $tenant->id)
        ->where('class_id', $class->id)
        ->where('subject_id', $subject->id)
        ->exists())->toBeTrue();
    expect(DB::table('teacher_class')
        ->where('tenant_id', $tenant->id)
        ->where('class_id', $class->id)
        ->where('user_id', $teacher->id)
        ->exists())->toBeTrue();
});

test('student and staff roles cannot create academic sessions', function (string $role) {
    $user = User::factory()->create();
    $tenant = academicManagementTenant($user);
    $tenant->users()->updateExistingPivot($user->id, ['role' => $role]);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.academic-sessions.store'), [
            'name' => '2027-2028',
            'code' => '2027-2028',
            'is_active' => true,
            'is_current' => false,
        ])
        ->assertForbidden();
})->with([Tenant::ROLE_STUDENT, Tenant::ROLE_STAFF]);
