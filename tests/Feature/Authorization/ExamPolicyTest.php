<?php

use App\Models\Branch;
use App\Models\Exam;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant1 = Tenant::create(['name' => 'Madrasa One']);
    $this->tenant2 = Tenant::create(['name' => 'Madrasa Two']);

    $this->madrasaAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->madrasaAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->branchAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);

    $this->staff = User::factory()->create();
    $this->tenant1->users()->attach($this->staff->id, ['role' => Tenant::ROLE_STAFF]);

    $tenantContext = app(TenantContext::class);
    $tenantContext->initialize(new Collection([$this->tenant1]), $this->tenant1);
    $this->class1 = MadrasaClass::create([
        'tenant_id' => $this->tenant1->id,
        'name' => 'Class 1',
        'type' => 'hifz',
        'session' => '2026',
        'is_active' => true,
    ]);

    $this->exam1 = Exam::create([
        'tenant_id' => $this->tenant1->id,
        'class_id' => $this->class1->id,
        'title' => 'Mid Term',
        'type' => 'midterm',
        'exam_date' => now()->addDays(7),
        'session' => '2026',
        'is_published' => false,
    ]);

    $tenantContext->initialize(new Collection([$this->tenant2]), $this->tenant2);
    $class2 = MadrasaClass::create([
        'name' => 'Other Tenant Class',
        'type' => 'hifz',
        'session' => '2026',
        'is_active' => true,
    ]);
    $this->otherTenantExam = Exam::create([
        'tenant_id' => $this->tenant2->id,
        'class_id' => $class2->id,
        'title' => 'Other Exam',
        'type' => 'midterm',
        'exam_date' => now()->addDays(7),
        'session' => '2026',
        'is_published' => false,
    ]);

    session(['current_tenant_id' => $this->tenant1->id]);
    $tenantContext->initialize(new Collection([$this->tenant1]), $this->tenant1);
});

test('ExamPolicy: viewAny allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', Exam::class))->toBeTrue();
});

test('ExamPolicy: viewAny allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('viewAny', Exam::class))->toBeTrue();
});

test('ExamPolicy: viewAny allows staff', function () {
    expect(Gate::forUser($this->staff)->allows('viewAny', Exam::class))->toBeTrue();
});

test('ExamPolicy: view allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->exam1))->toBeTrue();
});

test('ExamPolicy: view denies cross-tenant access', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->otherTenantExam))->toBeFalse();
});

test('ExamPolicy: create allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', Exam::class))->toBeTrue();
});

test('ExamPolicy: create allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('create', Exam::class))->toBeTrue();
});

test('ExamPolicy: create denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('create', Exam::class))->toBeFalse();
});

test('ExamPolicy: update allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('update', $this->exam1))->toBeTrue();
});

test('ExamPolicy: delete allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->exam1))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('delete', $this->exam1))->toBeFalse();
});

test('ExamPolicy: publish allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('publish', $this->exam1))->toBeTrue();
});

test('ExamPolicy: enterResults allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('enterResults', $this->exam1))->toBeTrue();
});

test('ExamPolicy: enterResults allows staff assigned to the exam class', function () {
    DB::table('teacher_class')->insert([
        'tenant_id' => $this->tenant1->id,
        'user_id' => $this->staff->id,
        'class_id' => $this->class1->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(Gate::forUser($this->staff)->allows('enterResults', $this->exam1))->toBeTrue();
});

test('branch admin cannot create an exam or enter results for another branch class', function () {
    $branchAdmin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Branch Exam Authorization']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Exam Branch A']);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Exam Branch B']);
    $branchAdmin->forceFill(['branch_id' => $branchA->id])->save();
    $otherBranchClass = MadrasaClass::create([
        'name' => 'Exam Branch B Class', 'type' => 'general', 'session' => '2026', 'branch_id' => $branchB->id,
    ]);
    $student = Student::create([
        'name' => 'Exam Branch B Student', 'gender' => 'male', 'status' => 'active',
        'branch_id' => $branchB->id, 'class_id' => $otherBranchClass->id,
    ]);
    $exam = Exam::create([
        'class_id' => $otherBranchClass->id, 'title' => 'Branch B Exam', 'type' => 'midterm',
        'exam_date' => now()->addDay(), 'session' => '2026',
    ]);

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.exams.store'), [
            'class_id' => $otherBranchClass->id, 'title' => 'Unauthorized Exam', 'type' => 'midterm',
        ])->assertForbidden();

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.exams.results.store', $exam), [
            'student_id' => $student->id,
            'results' => [['subject_id' => 1, 'marks_obtained' => 50]],
        ])->assertForbidden();

    $this->assertDatabaseMissing('exams', ['tenant_id' => $tenant->id, 'title' => 'Unauthorized Exam']);
    $this->assertDatabaseMissing('results', ['tenant_id' => $tenant->id, 'exam_id' => $exam->id, 'student_id' => $student->id]);
});

test('branch admin report-card ID cannot pair an own student with a foreign-branch exam', function () {
    $branchAdmin = User::factory()->create();
    $owner = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Branch Report Card Authorization']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Report Card Branch A']);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Report Card Branch B']);
    $branchAdmin->forceFill(['branch_id' => $branchA->id])->save();
    $classA = MadrasaClass::create(['name' => 'Report Card Class A', 'type' => 'general', 'session' => '2026', 'branch_id' => $branchA->id]);
    $classB = MadrasaClass::create(['name' => 'Report Card Class B', 'type' => 'general', 'session' => '2026', 'branch_id' => $branchB->id]);
    $studentA = Student::create(['name' => 'Branch A Report Student', 'gender' => 'female', 'status' => 'active', 'branch_id' => $branchA->id, 'class_id' => $classA->id]);
    $studentB = Student::create(['name' => 'Branch B Report Student', 'gender' => 'male', 'status' => 'active', 'branch_id' => $branchB->id, 'class_id' => $classB->id]);
    $examB = Exam::create(['class_id' => $classB->id, 'title' => 'Branch B Report Exam', 'type' => 'midterm', 'is_published' => true]);
    StudentExamSummary::create([
        'exam_id' => $examB->id, 'student_id' => $studentB->id, 'total_marks' => 100,
        'obtained_marks' => 80, 'percentage' => 80, 'grade' => 'A', 'passed' => true, 'position' => 1,
    ]);

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.exams.report-card', [$examB, $studentA]))
        ->assertForbidden();
    $this->actingAs($owner)->get(route('admin.exams.report-card', [$examB, $studentB]))
        ->assertOk();
});
