<?php

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

function teacherSubjectTenant(User $teacher): Tenant
{
    $tenant = Tenant::create(['name' => 'Teacher Subject Madrasa']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

function teacherSubjectClass(string $name): MadrasaClass
{
    return MadrasaClass::create([
        'name' => $name,
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
}

function teacherSubject(string $name, MadrasaClass $class, ?int $teacherId): Subject
{
    return Subject::create([
        'class_id' => $class->id,
        'name' => $name,
        'code' => strtoupper(substr($name, 0, 3)),
        'description' => 'Initial description',
        'teacher_id' => $teacherId,
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
    ]);
}

test('teacher can view assigned subjects and update only the description', function () {
    $teacher = User::factory()->create();
    $tenant = teacherSubjectTenant($teacher);
    $class = teacherSubjectClass('Darja Awla');
    $subject = teacherSubject('Quran', $class, $teacher->id);

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('teacher.subjects.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('teacher/subjects')
            ->has('subjects.data', 1)
            ->where('subjects.data.0.name', 'Quran')
            ->where('subjects.data.0.is_mine', true));

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('teacher.subjects.update', $subject), [
            'description' => 'Updated by assigned teacher',
        ])
        ->assertSessionHasNoErrors();

    expect($subject->refresh()->description)->toBe('Updated by assigned teacher');

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('teacher.subjects.update', $subject), [
            'description' => 'Should not save',
            'class_id' => $class->id + 1,
        ])
        ->assertSessionHasErrors('class_id');

    expect($subject->refresh()->description)->toBe('Updated by assigned teacher')
        ->and($subject->class_id)->toBe($class->id);
});

test('teacher cannot update a subject that is not assigned to them', function () {
    $teacher = User::factory()->create();
    $otherTeacher = User::factory()->create();
    $tenant = teacherSubjectTenant($teacher);
    $tenant->users()->attach($otherTeacher->id, ['role' => Tenant::ROLE_STAFF]);
    $class = teacherSubjectClass('Darja Saniya');
    $subject = teacherSubject('Fiqh', $class, $otherTeacher->id);

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('teacher.subjects.update', $subject), ['description' => 'Unauthorized'])
        ->assertForbidden();

    expect($subject->refresh()->description)->toBe('Initial description');
});

test('teacher can view students in an assigned Darja but not another Darja', function () {
    $teacher = User::factory()->create();
    $otherTeacher = User::factory()->create();
    $tenant = teacherSubjectTenant($teacher);
    $tenant->users()->attach($otherTeacher->id, ['role' => Tenant::ROLE_STAFF]);
    $class = teacherSubjectClass('Darja Awla');
    $otherClass = teacherSubjectClass('Darja Saniya');
    $subject = teacherSubject('Hadith', $class, $teacher->id);
    $otherSubject = teacherSubject('Arabic', $otherClass, $otherTeacher->id);
    $studentUser = User::factory()->create();
    $student = Student::create([
        'user_id' => $studentUser->id,
        'name' => 'Assigned Student',
        'status' => 'active',
        'class_id' => $class->id,
        'academic_year' => '2026',
    ]);
    StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'academic_year' => '2026',
        'started_at' => '2026-01-01',
        'status' => 'active',
    ]);

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('teacher.subjects.students', $subject))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('teacher/subject-students')
            ->has('students.data', 1)
            ->where('students.data.0.name', 'Assigned Student'));

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('teacher.subjects.students', $otherSubject))
        ->assertForbidden();
});

test('the number of students is the same as in the register', function () {
    $teacher = User::factory()->create();
    $tenant = teacherSubjectTenant($teacher);
    [$class, $other] = [teacherSubjectClass('Darja Awla'), teacherSubjectClass('Darja Saniya')];
    $subject = teacherSubject('Hadith', $class, $teacher->id);
    // Only the first has a record of enrolment.
    foreach (['Zaid', 'Ahmad'] as $name) {
        $students[] = Student::create(['name' => $name, 'status' => 'active', 'class_id' => $class->id, 'academic_year' => '2026']);
    }
    StudentEnrollment::create(['student_id' => $students[0]->id, 'class_id' => $class->id, 'academic_year' => '2026', 'started_at' => '2026-01-01', 'status' => 'active']);
    Student::create(['name' => 'Has left', 'status' => 'left', 'class_id' => $class->id, 'academic_year' => '2026']);
    Student::create(['name' => 'Elsewhere', 'status' => 'active', 'class_id' => $other->id, 'academic_year' => '2026']);

    openAs($teacher, $tenant)->get(route('teacher.subjects.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('subjects.data', 1)->where('subjects.data.0.student_count', 2));
    $this->get(route('teacher.subjects.students', $subject))->assertOk()
        ->assertInertia(fn ($page) => $page->has('students.data', 2)->where('students.data.0.name', 'Ahmad')->where('students.data.1.name', 'Zaid'));
});

test('teacher cannot create or delete subjects', function () {
    $teacher = User::factory()->create();
    $tenant = teacherSubjectTenant($teacher);
    $class = teacherSubjectClass('Darja Awla');
    $subject = teacherSubject('Quran', $class, $teacher->id);

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.subjects.store'), [
            'class_id' => $class->id,
            'name' => 'New subject',
        ])
        ->assertForbidden();

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.subjects.destroy', $subject))
        ->assertForbidden();

    expect(Subject::count())->toBe(1);
});
