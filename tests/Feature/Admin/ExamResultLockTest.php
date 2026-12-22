<?php

use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

function examLockFixture(bool $published = true): array
{
    $tenant = Tenant::create(['name' => 'Exam Lock Tenant']);
    $admin = User::factory()->create();
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $class = MadrasaClass::create([
        'tenant_id' => $tenant->id,
        'name' => 'Exam Lock Class',
        'type' => 'hifz',
        'session' => '2026',
        'is_active' => true,
    ]);
    $exam = Exam::create([
        'tenant_id' => $tenant->id,
        'class_id' => $class->id,
        'title' => 'Published Results',
        'type' => 'midterm',
        'is_published' => $published,
    ]);

    return [$tenant, $admin, $exam];
}

function assignedTeacher(Tenant $tenant, Exam $exam): User
{
    $teacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $exam->class_id]);

    return $teacher;
}

function marksPayload(Exam $exam): array
{
    $student = Student::create(['class_id' => $exam->class_id, 'name' => 'Marked Student', 'roll_number' => 'R-20', 'registration_number' => 'REG-20']);
    $subject = Subject::create(['class_id' => $exam->class_id, 'name' => 'Tajweed', 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);

    return [
        'exam_id' => $exam->id,
        'class_id' => $exam->class_id,
        'subject_id' => $subject->id,
        'entries' => [['student_id' => $student->id, 'marks' => 90]],
    ];
}

test('published exam result edits are rejected without unlockResults', function () {
    [$tenant, , $exam] = examLockFixture();
    $teacher = assignedTeacher($tenant, $exam);

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.marks.store'), marksPayload($exam))
        ->assertStatus(422)
        ->assertSee('Published results are locked');

    $this->assertDatabaseMissing('results', ['exam_id' => $exam->id]);
});

test('a teacher can save draft marks but cannot publish them', function () {
    [$tenant, , $exam] = examLockFixture(published: false);
    $teacher = assignedTeacher($tenant, $exam);
    $payload = marksPayload($exam);

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.marks.store'), [...$payload, 'publish' => true])
        ->assertForbidden();
    $this->assertDatabaseMissing('results', ['exam_id' => $exam->id]);

    $this->actingAs($teacher)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.marks.store'), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    $this->assertDatabaseHas('results', ['exam_id' => $exam->id, 'marks_obtained' => 90]);
    expect((bool) $exam->fresh()->is_published)->toBeFalse();
});

test('unpublishing requires a reason and records an audit row', function () {
    [$tenant, $admin, $exam] = examLockFixture();

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.exams.unpublish', $exam), [])
        ->assertSessionHasErrors('reason');

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.exams.unpublish', $exam), ['reason' => 'Correcting a verified data issue.'])
        ->assertRedirect();

    expect($exam->fresh()->is_published)->toBeFalse()
        ->and(DB::table('exam_result_audits')->where('exam_id', $exam->id)->where('action', 'unpublish')->value('reason'))
        ->toBe('Correcting a verified data issue.');
});

test('public lookup hides results after an exam is unpublished', function () {
    [$tenant, $admin, $exam] = examLockFixture();
    config(['madrasa.public_tenant_id' => $tenant->id]);
    $student = Student::create([
        'class_id' => $exam->class_id,
        'name' => 'Result Student',
        'roll_number' => 'R-10',
        'registration_number' => 'REG-10',
    ]);
    $subject = Subject::create([
        'class_id' => $exam->class_id,
        'name' => 'Quran',
        'total_marks' => 100,
        'passing_marks' => 40,
        'is_active' => true,
    ]);
    Result::create([
        'exam_id' => $exam->id,
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'marks_obtained' => 80,
    ]);

    $this->post(route('results.internal'), ['roll' => 'R-10', 'reg' => 'REG-10'])
        ->assertSessionHas('result_data');

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.exams.unpublish', $exam), ['reason' => 'Correction approved.'])
        ->assertRedirect();

    $this->post(route('results.internal'), ['roll' => 'R-10', 'reg' => 'REG-10'])
        ->assertSessionHas('result_error');
});
