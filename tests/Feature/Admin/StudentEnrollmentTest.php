<?php

use App\Models\AcademicSession;
use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

function createEnrollmentTenant(User $user): Tenant
{
    $tenant = Tenant::create(['name' => 'Enrollment Madrasa']);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

test('admin promotes a student and preserves the prior enrollment', function () {
    $admin = User::factory()->create();
    $tenant = createEnrollmentTenant($admin);
    $currentSession = AcademicSession::create(['name' => '2026', 'code' => '2026', 'is_active' => true, 'is_current' => true]);
    $targetSession = AcademicSession::create(['name' => '2027', 'code' => '2027', 'is_active' => true]);
    $currentClass = MadrasaClass::create(['name' => 'Class 1', 'type' => 'general', 'session' => '2026', 'academic_session_id' => $currentSession->id]);
    $targetClass = MadrasaClass::create(['name' => 'Class 2', 'type' => 'general', 'session' => '2027', 'academic_session_id' => $targetSession->id]);
    $student = Student::create([
        'name' => 'Promoted Student',
        'gender' => 'male',
        'status' => 'active',
        'class_id' => $currentClass->id,
        'academic_year' => '2026',
    ]);
    StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $currentClass->id,
        'academic_year' => '2026',
        'started_at' => '2026-01-01',
        'status' => 'active',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.promote', $student), [
            'class_id' => $targetClass->id,
            'academic_session_id' => $targetSession->id,
            'started_at' => '2027-01-01',
            'reason' => 'Passed current class',
        ])
        ->assertSessionHasNoErrors();

    expect($student->refresh()->class_id)->toBe($targetClass->id);
    expect(StudentEnrollment::where('student_id', $student->id)->count())->toBe(2);
    expect(StudentEnrollment::where('student_id', $student->id)
        ->where('status', 'promoted')
        ->exists())->toBeTrue();
    expect(StudentEnrollment::where('student_id', $student->id)
        ->where('academic_year', '2027')
        ->where('class_id', $targetClass->id)
        ->where('status', 'active')
        ->exists())->toBeTrue();
});

test('promotion accepts a legacy class whose session label matches the target session', function () {
    $admin = User::factory()->create();
    $tenant = createEnrollmentTenant($admin);
    $session = AcademicSession::create([
        'name' => '2027',
        'code' => '2027',
        'is_active' => true,
        'is_current' => true,
    ]);
    $targetClass = MadrasaClass::create([
        'name' => 'Legacy target',
        'type' => 'general',
        'session' => '2027',
    ]);
    $student = Student::create([
        'name' => 'Legacy Enrollment Student',
        'gender' => 'female',
        'status' => 'active',
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.promote', $student), [
            'class_id' => $targetClass->id,
            'academic_session_id' => $session->id,
        ])
        ->assertSessionHasNoErrors();

    expect($student->refresh()->academic_session_id)->toBe($session->id);
});

test('duplicate promotion is blocked', function () {
    $admin = User::factory()->create();
    $tenant = createEnrollmentTenant($admin);
    $session = AcademicSession::create(['name' => '2027', 'code' => '2027', 'is_active' => true, 'is_current' => true]);
    $targetClass = MadrasaClass::create(['name' => 'Target', 'type' => 'general', 'session' => '2027', 'academic_session_id' => $session->id]);
    $student = Student::create([
        'name' => 'Duplicate Student',
        'gender' => 'female',
        'status' => 'active',
        'academic_year' => '2027',
    ]);
    StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $targetClass->id,
        'academic_year' => '2027',
        'started_at' => '2027-01-01',
        'status' => 'active',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.promote', $student), [
            'class_id' => $targetClass->id,
            'academic_session_id' => $session->id,
            'started_at' => '2027-01-02',
        ])
        ->assertSessionHasErrors([
            'class_id' => 'This student already has an enrollment for the selected class and academic session.',
        ]);

    expect(StudentEnrollment::where('student_id', $student->id)
        ->where('class_id', $targetClass->id)
        ->count())->toBe(1);
});

test('branch admins cannot promote a student into another branch class or section', function () {
    $branchAdmin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Branch Enrollment Madrasa']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $currentSession = AcademicSession::create(['name' => '2026', 'code' => '2026', 'is_active' => true, 'is_current' => true]);
    $targetSession = AcademicSession::create(['name' => '2027', 'code' => '2027', 'is_active' => true]);

    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Enrollment Branch A']);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Enrollment Branch B']);
    giveBranch($branchAdmin, $branchA);
    $currentClass = MadrasaClass::create([
        'name' => 'Current Branch Class', 'type' => 'general', 'session' => '2026', 'academic_session_id' => $currentSession->id, 'branch_id' => $branchA->id,
    ]);
    $otherBranchClass = MadrasaClass::create([
        'name' => 'Other Branch Class', 'type' => 'general', 'session' => '2027', 'academic_session_id' => $targetSession->id, 'branch_id' => $branchB->id,
    ]);
    $student = Student::create([
        'name' => 'Branch Promotion Student', 'gender' => 'male', 'status' => 'active',
        'branch_id' => $branchA->id, 'class_id' => $currentClass->id,
    ]);
    $enrollment = StudentEnrollment::create([
        'student_id' => $student->id, 'class_id' => $currentClass->id, 'branch_id' => $branchA->id,
        'academic_year' => '2026', 'started_at' => '2026-01-01', 'status' => 'active',
    ]);

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.promote', $student), [
            'class_id' => $otherBranchClass->id, 'academic_session_id' => $targetSession->id, 'started_at' => '2027-01-01',
        ])->assertForbidden();

    // A class with no branch is for the owner and admins only.
    $unassigned = MadrasaClass::create([
        'name' => 'Unassigned Enrollment Class', 'type' => 'general', 'session' => '2027', 'academic_session_id' => $targetSession->id,
    ]);
    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.promote', $student), [
            'class_id' => $unassigned->id, 'academic_session_id' => $targetSession->id, 'started_at' => '2027-01-01',
        ])->assertForbidden();

    $ownClass = MadrasaClass::create([
        'name' => 'Next Branch Class', 'type' => 'general', 'session' => '2027', 'academic_session_id' => $targetSession->id, 'branch_id' => $branchA->id,
    ]);
    $otherBranchSection = StudentSection::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branchB->id,
        'class_id' => $ownClass->id, 'name' => 'Other Branch Section', 'is_active' => true,
    ]);
    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.promote', $student), [
            'class_id' => $ownClass->id, 'section_id' => $otherBranchSection->id,
            'academic_session_id' => $targetSession->id, 'started_at' => '2027-01-01',
        ])->assertSessionHasErrors('section_id');

    expect($student->fresh()->class_id)->toBe($currentClass->id)
        ->and($enrollment->fresh()->status)->toBe('active')
        ->and(StudentEnrollment::where('student_id', $student->id)->count())->toBe(1);
});
