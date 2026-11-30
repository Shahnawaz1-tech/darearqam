<?php

use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant1 = Tenant::create(['name' => 'Madrasa One']);
    $this->tenant2 = Tenant::create(['name' => 'Madrasa Two']);

    $this->madrasaAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->madrasaAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->branchAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_ADMIN]);

    $this->staff = User::factory()->create();
    $this->tenant1->users()->attach($this->staff->id, ['role' => Tenant::ROLE_STAFF]);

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
        'type' => 'written',
        'exam_date' => now()->addDays(7),
        'session' => '2026',
        'is_published' => false,
    ]);

    $this->otherTenantExam = Exam::create([
        'tenant_id' => $this->tenant2->id,
        'class_id' => $this->class1->id,
        'title' => 'Other Exam',
        'type' => 'written',
        'exam_date' => now()->addDays(7),
        'session' => '2026',
        'is_published' => false,
    ]);

    session(['current_tenant_id' => $this->tenant1->id]);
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

test('ExamPolicy: enterResults allows staff', function () {
    expect(Gate::forUser($this->staff)->allows('enterResults', $this->exam1))->toBeTrue();
});