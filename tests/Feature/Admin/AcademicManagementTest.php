<?php

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentSection;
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
    AdmissionDepartment::create(['name' => 'General', 'code' => 'GENERAL']);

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

test('admin can create a class tied to an active academic session', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026',
        'is_active' => true,
        'is_current' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.classes.store'), [
            'name' => 'Hifz Group A',
            'type' => 'hifz',
            'department_id' => AdmissionDepartment::query()->value('id'),
            'academic_session_id' => $session->id,
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $class = MadrasaClass::where('name', 'Hifz Group A')->firstOrFail();
    expect($class->academic_session_id)->toBe($session->id)
        ->and($class->session)->toBe($session->name);
    expect(DB::table('class_academic_session')
        ->where('tenant_id', $tenant->id)
        ->where('class_id', $class->id)
        ->where('academic_session_id', $session->id)
        ->exists())->toBeTrue();
});

test('legacy session labels are linked to matching academic session records', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Legacy Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    $student = Student::create([
        'name' => 'Legacy Student',
        'gender' => 'male',
        'status' => 'active',
        'session' => '2026',
        'academic_year' => '2026',
    ]);
    $enrollment = StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'academic_year' => '2026',
        'started_at' => '2026-08-01',
        'status' => 'active',
        'created_by' => $admin->id,
    ]);

    $migration = require database_path('migrations/2027_12_03_000001_backfill_academic_session_foreign_keys.php');
    $migration->up();

    expect($class->refresh()->academic_session_id)->toBe($session->id);
    expect($student->refresh()->academic_session_id)->toBe($session->id);
    expect($enrollment->refresh()->academic_session_id)->toBe($session->id);
    expect(DB::table('class_academic_session')
        ->where('tenant_id', $tenant->id)
        ->where('class_id', $class->id)
        ->where('academic_session_id', $session->id)
        ->exists())->toBeTrue();
});

test('admin cannot make an inactive academic session current', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.academic-sessions.store'), [
            'name' => '2027-2028',
            'code' => '2027',
            'is_active' => false,
            'is_current' => true,
        ])
        ->assertSessionHasErrors('is_current');

    expect(AcademicSession::where('code', '2027')->exists())->toBeFalse();
});

test('admin cannot delete an academic session assigned to a student', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026',
        'is_active' => true,
        'is_current' => true,
    ]);
    Student::create([
        'name' => 'Current Student',
        'gender' => 'male',
        'status' => 'active',
        'academic_session_id' => $session->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.academic-sessions.destroy', $session))
        ->assertStatus(422);

    $this->assertModelExists($session);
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
        'department_id' => AdmissionDepartment::query()->value('id'),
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
            'department_id' => AdmissionDepartment::query()->value('id'),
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

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.classes.update', $class), [
            'name' => 'Darja Awla Renamed',
            'type' => 'general',
            'department_id' => AdmissionDepartment::query()->value('id'),
            'academic_session_id' => $session->id,
            'is_active' => true,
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

test('admin cannot change a class academic session after enrollment history exists', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $currentSession = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026',
        'is_active' => true,
        'is_current' => true,
    ]);
    $nextSession = AcademicSession::create([
        'name' => '2027-2028',
        'code' => '2027',
        'is_active' => true,
        'is_current' => false,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Darja Awla',
        'type' => 'general',
        'session' => $currentSession->name,
        'academic_session_id' => $currentSession->id,
        'is_active' => true,
    ]);
    $student = Student::create([
        'name' => 'Enrolled Student',
        'gender' => 'male',
        'status' => 'active',
        'class_id' => $class->id,
        'academic_session_id' => $currentSession->id,
        'academic_year' => $currentSession->name,
    ]);
    StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'academic_session_id' => $currentSession->id,
        'academic_year' => $currentSession->name,
        'started_at' => '2026-08-01',
        'status' => 'active',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.classes.update', $class), [
            'name' => $class->name,
            'type' => $class->type,
            'department_id' => AdmissionDepartment::query()->value('id'),
            'academic_session_id' => $nextSession->id,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('academic_session_id');

    expect($class->refresh()->academic_session_id)->toBe($currentSession->id);
});

test('admin cannot move a populated section to another class', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $class = MadrasaClass::create(['name' => 'Class A', 'type' => 'general', 'session' => '2026']);
    $otherClass = MadrasaClass::create(['name' => 'Class B', 'type' => 'general', 'session' => '2026']);
    $section = StudentSection::create([
        'name' => 'Section A',
        'class_id' => $class->id,
        'is_active' => true,
    ]);
    $student = Student::create([
        'name' => 'Section Student',
        'gender' => 'male',
        'status' => 'active',
        'class_id' => $class->id,
        'section_id' => $section->id,
    ]);
    StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'section_id' => $section->id,
        'academic_year' => '2026',
        'started_at' => '2026-01-01',
        'status' => 'active',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.sections.update', $section), [
            'name' => $section->name,
            'class_id' => $otherClass->id,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('class_id');

    expect($section->refresh()->class_id)->toBe($class->id);

    $emptySection = StudentSection::create([
        'name' => 'Empty Section',
        'class_id' => $class->id,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.sections.update', $emptySection), [
            'name' => $emptySection->name,
            'class_id' => $otherClass->id,
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($emptySection->refresh()->class_id)->toBe($otherClass->id);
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
