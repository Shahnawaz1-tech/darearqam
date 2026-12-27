<?php

use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

test('parents cannot view another family student in the parent portal', function () {
    $tenant = Tenant::create(['name' => 'Parent Portal Tenant']);
    $parent = User::factory()->create(['is_parent_account' => true]);
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $ownChild = Student::create(['name' => 'Own Child', 'gender' => 'male', 'status' => 'active']);
    StudentGuardian::create([
        'student_id' => $ownChild->id,
        'user_id' => $parent->id,
        'name' => $parent->name,
        'relationship' => 'Father',
        'is_primary' => true,
    ]);
    $otherChild = Student::create(['name' => 'Other Child', 'gender' => 'female', 'status' => 'active']);

    $this->actingAs($parent)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.children.show', $otherChild))
        ->assertNotFound();
});

test('each linked guardian can view a child and revocation immediately removes access', function () {
    $tenant = Tenant::create(['name' => 'Guardian Revocation Tenant']);
    $firstParent = User::factory()->create(['is_parent_account' => true]);
    $secondParent = User::factory()->create(['is_parent_account' => true]);
    $tenant->users()->attach($firstParent->id, ['role' => Tenant::ROLE_PARENT]);
    $tenant->users()->attach($secondParent->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $child = Student::create(['name' => 'Shared Guardians Child', 'gender' => 'female', 'status' => 'active']);

    foreach ([$firstParent, $secondParent] as $parent) {
        StudentGuardian::create([
            'student_id' => $child->id,
            'user_id' => $parent->id,
            'name' => $parent->name,
            'relationship' => 'Guardian',
        ]);
        $this->actingAs($parent)->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('parent.children.show', $child))
            ->assertOk();
    }

    StudentGuardian::query()->where('student_id', $child->id)->where('user_id', $firstParent->id)->delete();

    $this->actingAs($firstParent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.children.show', $child))
        ->assertNotFound();
    $this->actingAs($secondParent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.children.show', $child))
        ->assertOk();
});

test('parent portal hides unpublished exam results for a linked child', function () {
    $tenant = Tenant::create(['name' => 'Published Parent Results Tenant']);
    $parent = User::factory()->create(['is_parent_account' => true]);
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $class = MadrasaClass::create(['name' => 'Results Class', 'type' => 'general', 'session' => '2026']);
    $child = Student::create([
        'name' => 'Results Child', 'gender' => 'female', 'status' => 'active', 'class_id' => $class->id,
    ]);
    StudentGuardian::create([
        'student_id' => $child->id, 'user_id' => $parent->id, 'name' => $parent->name, 'relationship' => 'Guardian',
    ]);
    $subject = Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'total_marks' => 100, 'passing_marks' => 40]);
    $publishedExam = Exam::create([
        'class_id' => $class->id, 'title' => 'Published Exam', 'type' => 'midterm', 'is_published' => true,
    ]);
    $unpublishedExam = Exam::create([
        'class_id' => $class->id, 'title' => 'Unpublished Exam', 'type' => 'test', 'is_published' => false,
    ]);
    Result::create([
        'exam_id' => $publishedExam->id, 'student_id' => $child->id,
        'subject_id' => $subject->id, 'marks_obtained' => 80, 'grade' => 'A',
    ]);
    Result::create([
        'exam_id' => $unpublishedExam->id, 'student_id' => $child->id,
        'subject_id' => $subject->id, 'marks_obtained' => 20, 'grade' => 'F',
    ]);

    $this->actingAs($parent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.children.show', $child))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('resultsHistory', 1)
            ->where('resultsHistory.0.examId', $publishedExam->id)
            ->where('resultsHistory.0.exam', 'Published Exam')
            ->has('resultsHistory.0.subjects', 1)
            ->where('resultsHistory.0.subjects.0.marks', 80)
            ->where('resultsHistory.0.subjects.0.grade', 'A'));
});

test('parent Hifz detail is limited to the currently linked child', function () {
    $tenant = Tenant::create(['name' => 'Parent Hifz Privacy Tenant']);
    $parent = User::factory()->create(['is_parent_account' => true]);
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $ownChild = Student::create(['name' => 'Linked Hifz Child', 'gender' => 'male', 'status' => 'active']);
    $unrelatedChild = Student::create(['name' => 'Unrelated Hifz Child', 'gender' => 'female', 'status' => 'active']);
    StudentGuardian::create([
        'student_id' => $ownChild->id, 'user_id' => $parent->id,
        'name' => $parent->name, 'relationship' => 'Guardian',
    ]);
    HifzLog::create([
        'student_id' => $ownChild->id, 'date' => today(), 'type' => 'sabaq', 'status' => 'completed',
        'from_ref' => 'p1', 'to_ref' => 'p2', 'remarks' => 'LINKED_CHILD_HIFZ', 'grade' => 'good',
    ]);
    HifzLog::create([
        'student_id' => $unrelatedChild->id, 'date' => today(), 'type' => 'sabaq', 'status' => 'completed',
        'from_ref' => 'p3', 'to_ref' => 'p4', 'remarks' => 'UNRELATED_CHILD_HIFZ_SECRET', 'grade' => 'needs_work',
    ]);

    $this->actingAs($parent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.children.show', $ownChild))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('hifz', 1)
            ->where('hifz.0.remarks', 'LINKED_CHILD_HIFZ')
            ->missing('hifz.1'));
    $this->get(route('parent.children.show', $unrelatedChild))->assertNotFound();
});

test('revoked guardian cannot retrieve a child photo through its private file route', function () {
    Storage::fake('private');
    Storage::fake('public');
    $tenant = Tenant::create(['name' => 'Guardian Photo Revocation Tenant']);
    $parent = User::factory()->create(['is_parent_account' => true]);
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create(['name' => 'Photo Child', 'gender' => 'male', 'status' => 'active']);
    StudentGuardian::create([
        'student_id' => $student->id, 'user_id' => $parent->id,
        'name' => $parent->name, 'relationship' => 'Guardian',
    ]);
    $photoPath = "tenants/{$tenant->id}/students/photos/child.jpg";
    Storage::disk('private')->put($photoPath, 'authorized photo bytes');
    $student->update(['photo' => $photoPath]);

    $this->actingAs($parent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student-files.students.photo', $student))
        ->assertOk();
    StudentGuardian::where('student_id', $student->id)->where('user_id', $parent->id)->delete();

    $this->get(route('student-files.students.photo', $student))->assertForbidden();
});
