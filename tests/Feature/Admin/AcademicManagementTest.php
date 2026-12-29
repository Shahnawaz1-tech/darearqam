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

test('admin can create a Hijri session with only the compact form fields', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.academic-sessions.store'), [
            'name' => 'Session 1448–1449 AH',
            'admissions_open_at' => '2026-05-01',
            'admissions_close_at' => '2026-07-31',
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $session = AcademicSession::where('name', 'Session 1448–1449 AH')->firstOrFail();
    expect($session->code)->toBe('Session 1448–1449 AH')
        ->and($session->hijri_label)->toBe('Session 1448–1449 AH')
        ->and($session->is_current)->toBeTrue()
        ->and($session->admissions_open_at?->toDateString())->toBe('2026-05-01')
        ->and($session->admissions_close_at?->toDateString())->toBe('2026-07-31');
});

test('academic session names and admission date ranges are validated', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    AcademicSession::create([
        'name' => 'Session 1448–1449 AH',
        'code' => 'Session 1448–1449 AH',
        'is_active' => true,
        'is_current' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.academic-sessions.store'), [
            'name' => 'Session 1448–1449 AH',
            'admissions_open_at' => '2026-05-01',
            'admissions_close_at' => '2026-07-31',
            'is_active' => true,
        ])
        ->assertSessionHasErrors('name');

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.academic-sessions.store'), [
            'name' => 'Session 1449–1450 AH',
            'admissions_open_at' => '2026-07-31',
            'admissions_close_at' => '2026-07-01',
            'is_active' => true,
        ])
        ->assertSessionHasErrors('admissions_close_at');
});

test('admin can activate and deactivate a session through the compact status toggle', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => 'Session 1448–1449 AH',
        'code' => 'Session 1448–1449 AH',
        'is_active' => true,
        'is_current' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.academic-sessions.update', $session), [
            'name' => $session->name,
            'admissions_open_at' => '2026-05-01',
            'admissions_close_at' => '2026-07-31',
            'is_active' => false,
        ])
        ->assertSessionHasNoErrors();

    expect($session->refresh()->is_active)->toBeFalse()
        ->and($session->is_current)->toBeFalse();

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.academic-sessions.update', $session), [
            'name' => $session->name,
            'admissions_open_at' => '2026-05-01',
            'admissions_close_at' => '2026-07-31',
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();

    expect($session->refresh()->is_active)->toBeTrue()
        ->and($session->is_current)->toBeTrue();
});

test('tenant context is initialized before binding academic resources for updates and deletes', function () {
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
    $section = StudentSection::create([
        'name' => 'Section A',
        'class_id' => $class->id,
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
    $departmentId = $class->department_id;
    $clearTenantContext = fn () => app(TenantContext::class)->initialize(new Collection, null);

    $clearTenantContext();
    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.subjects.update', $subject), [
            'class_id' => $class->id,
            'name' => 'Quran and Tajweed',
            'code' => 'QUR',
            'is_active' => true,
            'total_marks' => 100,
            'passing_marks' => 40,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'name' => 'Quran and Tajweed']);

    $clearTenantContext();
    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.subjects.destroy', $subject))
        ->assertRedirect();
    $this->assertDatabaseMissing('subjects', ['id' => $subject->id]);

    $clearTenantContext();
    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.sections.update', $section), [
            'name' => 'Section A Updated',
            'class_id' => $class->id,
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $this->assertDatabaseHas('student_sections', ['id' => $section->id, 'name' => 'Section A Updated']);

    $clearTenantContext();
    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.sections.destroy', $section))
        ->assertRedirect();
    $this->assertDatabaseMissing('student_sections', ['id' => $section->id]);

    $clearTenantContext();
    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.classes.update', $class), [
            'name' => 'Darja Awla Updated',
            'type' => 'general',
            'department_id' => $departmentId,
            'academic_session_id' => $session->id,
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $this->assertDatabaseHas('classes', ['id' => $class->id, 'name' => 'Darja Awla Updated']);

    $clearTenantContext();
    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.classes.destroy', $class))
        ->assertRedirect();
    $this->assertDatabaseMissing('classes', ['id' => $class->id]);
});

test('admin can configure a Hijri label and an admission window for a session', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.academic-sessions.store'), [
            'name' => '2026-2027',
            'code' => '2026-2027',
            'hijri_label' => '1448-1449 AH',
            'starts_at' => '2026-08-01',
            'ends_at' => '2027-07-31',
            'admissions_open_at' => '2026-05-01',
            'admissions_close_at' => '2026-07-31',
            'description' => 'Academic year for the 2026-2027 term.',
            'is_active' => true,
            'is_current' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $session = AcademicSession::where('code', '2026-2027')->firstOrFail();
    expect($session->hijri_label)->toBe('1448-1449 AH')
        ->and($session->admissions_open_at?->toDateString())->toBe('2026-05-01')
        ->and($session->admissions_close_at?->toDateString())->toBe('2026-07-31')
        ->and($session->description)->toBe('Academic year for the 2026-2027 term.');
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

test('admin can set class code, description, capacity, and branch', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026-2027',
        'is_active' => true,
        'is_current' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.classes.store'), [
            'name' => 'Hifz Group A',
            'code' => 'HIFZ-A',
            'type' => 'hifz',
            'department_id' => AdmissionDepartment::query()->value('id'),
            'academic_session_id' => $session->id,
            'description' => 'Morning memorization group.',
            'capacity' => 24,
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $class = MadrasaClass::where('name', 'Hifz Group A')->firstOrFail();
    expect($class->code)->toBe('HIFZ-A')
        ->and($class->description)->toBe('Morning memorization group.')
        ->and($class->capacity)->toBe(24);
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

test('class management paginates and exposes sortable row metadata', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026-2027',
        'is_active' => true,
        'is_current' => true,
    ]);
    $department = AdmissionDepartment::query()->firstOrFail();

    foreach (range(0, 20) as $number) {
        $suffix = str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        MadrasaClass::create([
            'name' => "Class {$suffix}",
            'code' => "CLS-{$suffix}",
            'description' => "Description {$suffix}",
            'type' => 'general',
            'department_id' => $department->id,
            'session' => $session->name,
            'academic_session_id' => $session->id,
            'is_active' => true,
        ]);
    }

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.classes.index', ['sort' => 'name', 'direction' => 'asc desc']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/classes')
            ->has('classes.data', 20)
            ->where('classes.total', 21)
            ->where('classes.data.0.code', 'CLS-00')
            ->has('classes.data.0.created_at'));
});

test('section search returns its class and academic session relationships', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026-2027',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Class 20',
        'code' => 'CLS-20',
        'type' => 'general',
        'session' => $session->name,
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);
    StudentSection::create([
        'name' => 'Section 20',
        'code' => 'SEC-20',
        'description' => 'Section description 20',
        'class_id' => $class->id,
        'is_active' => true,
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.sections.index', [
            'search' => 'SEC-20',
            'sort' => 'class desc;drop table student_sections',
            'direction' => 'desc;drop',
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/sections')
            ->has('sections.data', 1)
            ->where('sections.total', 1)
            ->where('sections.data.0.class_name', 'Class 20')
            ->where('sections.data.0.class_session', '2026-2027')
            ->where('sections.data.0.code', 'SEC-20')
            ->has('sections.data.0.created_at'));
});

test('subject search returns its class and academic session relationships', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-2027',
        'code' => '2026-2027',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Class 20',
        'code' => 'CLS-20',
        'type' => 'general',
        'session' => $session->name,
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);
    Subject::create([
        'name' => 'Subject 20',
        'code' => 'SUB-20',
        'description' => 'Subject description 20',
        'class_id' => $class->id,
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.subjects.index', [
            'search' => 'SUB-20',
            'sort' => 'class desc;drop table subjects',
            'direction' => 'desc;drop',
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/subjects')
            ->has('subjects.data', 1)
            ->where('subjects.total', 1)
            ->where('subjects.data.0.class_name', 'Class 20')
            ->where('subjects.data.0.class_session', '2026-2027')
            ->where('subjects.data.0.code', 'SUB-20')
            ->has('subjects.data.0.created_at'));
});

test('admin can set section teacher, room, capacity, and description', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $class = MadrasaClass::create(['name' => 'Class A', 'type' => 'general', 'session' => '2026']);
    $teacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.sections.store'), [
            'name' => 'Section A',
            'class_id' => $class->id,
            'teacher_id' => $teacher->id,
            'room_number' => 'R-12',
            'capacity' => 18,
            'description' => 'First floor classroom.',
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $section = StudentSection::where('class_id', $class->id)->firstOrFail();
    expect($section->teacher_id)->toBe($teacher->id)
        ->and($section->room_number)->toBe('R-12')
        ->and($section->capacity)->toBe(18)
        ->and($section->description)->toBe('First floor classroom.');
});

test('admin cannot delete a section with enrollment history', function () {
    $admin = User::factory()->create();
    $tenant = academicManagementTenant($admin);
    $class = MadrasaClass::create(['name' => 'Class A', 'type' => 'general', 'session' => '2026']);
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
        'status' => 'promoted',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.sections.destroy', $section))
        ->assertStatus(422);

    $this->assertModelExists($section);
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
