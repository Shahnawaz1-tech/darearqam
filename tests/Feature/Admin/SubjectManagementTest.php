<?php

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

function subjectManagementTenant(User $user, string $role = Tenant::ROLE_OWNER): Tenant
{
    $tenant = Tenant::create(['name' => 'Subject Management Madrasa']);
    $tenant->users()->attach($user->id, ['role' => $role]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    AdmissionDepartment::create(['name' => 'General', 'code' => 'GENERAL']);

    return $tenant;
}

function subjectManagementClass(string $name): MadrasaClass
{
    return MadrasaClass::create([
        'name' => $name,
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
}

function subjectManagementPayload(int $classId, ?int $teacherId = null): array
{
    return [
        'class_id' => $classId,
        'name' => 'Quran',
        'code' => 'QUR-1',
        'description' => 'Quran studies',
        'teacher_id' => $teacherId,
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ];
}

test('admin can create a Darja and create, assign, edit, and delete subjects', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026',
        'code' => '2026',
        'is_active' => true,
        'is_current' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.classes.store'), [
            'name' => 'Darja Awla',
            'type' => 'general',
            'department_id' => AdmissionDepartment::query()->value('id'),
            'academic_session_id' => $session->id,
            'is_active' => true,
        ])
        ->assertRedirect();

    $class = MadrasaClass::where('name', 'Darja Awla')->firstOrFail();
    $teacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.subjects.store'), subjectManagementPayload($class->id, $teacher->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Subject::count())->toBe(1);
    $subject = Subject::where('code', 'QUR-1')->firstOrFail();
    expect($subject->class_id)->toBe($class->id)
        ->and($subject->teacher_id)->toBe($teacher->id);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.subjects.update', $subject), [
            ...subjectManagementPayload($class->id, $teacher->id),
            'name' => 'Quran and Tajweed',
        ])
        ->assertSessionHasNoErrors();

    expect($subject->refresh()->name)->toBe('Quran and Tajweed');

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.subjects.destroy', $subject))
        ->assertRedirect();

    $this->assertDatabaseMissing('subjects', ['id' => $subject->id]);
});

test('admin class list counts active students from active enrollments', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $class = subjectManagementClass('Darja Saniya');
    $activeStudent = Student::create(['name' => 'Enrolled Student', 'status' => 'active']);
    $inactiveStudent = Student::create(['name' => 'Inactive Student', 'status' => 'inactive']);
    Student::create([
        'name' => 'Legacy Student',
        'status' => 'active',
        'class_id' => $class->id,
    ]);

    foreach ([$activeStudent, $inactiveStudent] as $student) {
        StudentEnrollment::create([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'academic_year' => '2026',
            'started_at' => '2026-01-01',
            'status' => 'active',
        ]);
    }

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.classes.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/classes')
            ->where('classes.data.0.student_count', 1));
});

test('an admin can view subject details', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $class = subjectManagementClass('Local Darja');
    $subject = Subject::create([
        'class_id' => $class->id,
        'name' => 'Quran',
        'code' => 'QUR-1',
        'description' => 'Quran studies',
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.subjects.show', $subject))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/subject')
            ->where('subject.id', $subject->id)
            ->where('subject.class_name', 'Local Darja')
            ->where('subject.code', 'QUR-1')
            ->where('canManage', true));
});

test('an admin cannot view another madrasa subject directly', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $otherTenant = Tenant::create(['name' => 'Other Madrasa']);
    $otherAdmin = User::factory()->create();
    $otherTenant->users()->attach($otherAdmin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $otherClass = subjectManagementClass('Other Darja');
    $otherSubject = Subject::create([
        'class_id' => $otherClass->id,
        'name' => 'Other Quran',
        'code' => 'OTHER-QUR',
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.subjects.show', $otherSubject->id))
        ->assertNotFound();
});

test('admin cannot assign a subject to a Darja or teacher from another tenant', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $localClass = subjectManagementClass('Local Darja');

    $otherTenant = Tenant::create(['name' => 'Other Madrasa']);
    $otherTeacher = User::factory()->create();
    $otherTenant->users()->attach($otherTeacher->id, ['role' => Tenant::ROLE_STAFF]);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $otherClass = subjectManagementClass('Other Darja');
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.subjects.store'), subjectManagementPayload($otherClass->id, $otherTeacher->id))
        ->assertSessionHasErrors(['class_id', 'teacher_id']);

    expect(Subject::count())->toBe(0);
});

test('admin subject validation rejects passing marks above total marks', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $class = subjectManagementClass('Darja Saniya');
    $payload = subjectManagementPayload($class->id);
    $payload['total_marks'] = 40;
    $payload['passing_marks'] = 50;

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.subjects.store'), $payload)
        ->assertSessionHasErrors('passing_marks');

    expect(Subject::count())->toBe(0);
});

test('admin cannot create duplicate subject codes in the same class', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $class = subjectManagementClass('Darja Saniya');
    Subject::create([
        'class_id' => $class->id,
        'name' => 'Existing Quran',
        'code' => 'QUR-1',
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.subjects.store'), subjectManagementPayload($class->id))
        ->assertSessionHasErrors('code');

    expect(Subject::where('class_id', $class->id)->where('code', 'QUR-1')->count())->toBe(1);
});

test('admin cannot delete a subject referenced by an exam result', function () {
    $admin = User::factory()->create();
    $tenant = subjectManagementTenant($admin);
    $class = subjectManagementClass('Darja Saniya');
    $subject = Subject::create([
        'class_id' => $class->id,
        'name' => 'Quran',
        'code' => 'QUR-1',
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);
    $student = Student::create(['name' => 'Exam Student', 'gender' => 'male', 'status' => 'active']);
    $exam = Exam::create([
        'class_id' => $class->id,
        'title' => 'Annual Exam',
        'type' => 'annual',
        'session' => '2026',
    ]);
    Result::create([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'marks_obtained' => 75,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.subjects.destroy', $subject))
        ->assertStatus(422);

    $this->assertModelExists($subject);
});

test('students cannot access the admin subject management actions', function () {
    $student = User::factory()->create();
    $tenant = subjectManagementTenant($student, 'student');

    $this->actingAs($student)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.subjects.store'), subjectManagementPayload(1))
        ->assertForbidden();
});
