<?php

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

function studentCoursesTenant(User $user): Tenant
{
    $tenant = Tenant::create(['name' => 'Student Courses Madrasa']);
    $tenant->users()->attach($user->id, ['role' => 'student']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

function studentCoursesClass(string $name): MadrasaClass
{
    return MadrasaClass::create([
        'name' => $name,
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
}

function studentCoursesSubject(string $name, MadrasaClass $class, bool $active = true): Subject
{
    return Subject::create([
        'class_id' => $class->id,
        'name' => $name,
        'code' => strtoupper(substr($name, 0, 3)),
        'description' => "{$name} lessons",
        'is_active' => $active,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);
}

function studentEnrollmentFor(Student $student, MadrasaClass $class): StudentEnrollment
{
    return StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'academic_year' => '2026',
        'started_at' => '2026-01-01',
        'status' => 'active',
    ]);
}

test('student sees only active subjects from their current enrollment', function () {
    $user = User::factory()->create();
    $tenant = studentCoursesTenant($user);
    $legacyClass = studentCoursesClass('Legacy Darja');
    $currentClass = studentCoursesClass('Darja Saniya');
    $otherClass = studentCoursesClass('Darja Awla');
    $student = Student::create([
        'user_id' => $user->id,
        'name' => 'Current Student',
        'status' => 'active',
        'class_id' => $legacyClass->id,
        'academic_year' => '2026',
    ]);
    studentEnrollmentFor($student, $currentClass);
    $otherStudentUser = User::factory()->create();
    $tenant->users()->attach($otherStudentUser->id, ['role' => 'student']);
    $otherStudent = Student::create([
        'user_id' => $otherStudentUser->id,
        'name' => 'Other Student',
        'status' => 'active',
        'class_id' => $otherClass->id,
        'academic_year' => '2026',
    ]);
    studentEnrollmentFor($otherStudent, $otherClass);
    studentCoursesSubject('Arabic Grammar', $currentClass);
    studentCoursesSubject('Inactive Fiqh', $currentClass, false);
    studentCoursesSubject('Other Darja Quran', $otherClass);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.courses'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('student/section')
            ->where('currentDarja.name', 'Darja Saniya')
            ->has('subjects', 1)
            ->where('subjects.0.name', 'Arabic Grammar')
            ->where('subjects.0.status', 'active'));
});

test('student with no active enrollment receives the no Darja state', function () {
    $user = User::factory()->create();
    $tenant = studentCoursesTenant($user);
    $legacyClass = studentCoursesClass('Legacy Darja');
    $student = Student::create([
        'user_id' => $user->id,
        'name' => 'Unassigned Student',
        'status' => 'active',
        'class_id' => $legacyClass->id,
    ]);
    studentCoursesSubject('Legacy subject', $legacyClass);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.courses'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('currentDarja', null)
            ->has('subjects', 0));
});

test('student with an enrollment but no subjects receives an empty subject list', function () {
    $user = User::factory()->create();
    $tenant = studentCoursesTenant($user);
    $class = studentCoursesClass('Darja Awla');
    $student = Student::create([
        'user_id' => $user->id,
        'name' => 'No Subjects Student',
        'status' => 'active',
        'class_id' => $class->id,
        'academic_year' => '2026',
    ]);
    studentEnrollmentFor($student, $class);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.courses'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('currentDarja.name', 'Darja Awla')
            ->has('subjects', 0));
});

test('student cannot access another tenant or mutate the subject catalog', function () {
    $user = User::factory()->create();
    $tenant = studentCoursesTenant($user);
    $class = studentCoursesClass('Darja Awla');
    $student = Student::create([
        'user_id' => $user->id,
        'name' => 'Tenant Student',
        'status' => 'active',
        'class_id' => $class->id,
        'academic_year' => '2026',
    ]);
    studentEnrollmentFor($student, $class);
    $subject = studentCoursesSubject('Quran', $class);

    $otherTenant = Tenant::create(['name' => 'Foreign Madrasa']);
    $otherStudentUser = User::factory()->create();
    $otherTenant->users()->attach($otherStudentUser->id, ['role' => 'student']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $otherClass = studentCoursesClass('Foreign Darja');
    $otherSubject = studentCoursesSubject('Foreign Subject', $otherClass);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.courses'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('subjects', 1)
            ->where('subjects.0.name', 'Quran'));

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.subjects.update', $otherSubject), [
            'name' => 'Changed',
        ])
        ->assertNotFound();

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.subjects.store'), [
            'class_id' => $class->id,
            'name' => 'Unauthorized subject',
        ])
        ->assertForbidden();

    expect($subject->refresh()->name)->toBe('Quran');
});
