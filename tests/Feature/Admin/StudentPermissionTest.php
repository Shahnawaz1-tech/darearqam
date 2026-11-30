<?php

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

test('student policy allows a student to view only linked own profile', function () {
    $tenant = Tenant::create(['name' => 'Permission Madrasa']);
    $studentUser = User::factory()->create();
    $otherUser = User::factory()->create();
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($otherUser->id, ['role' => Tenant::ROLE_STUDENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $student = Student::create([
        'user_id' => $studentUser->id,
        'name' => 'Owned Student',
        'gender' => 'male',
        'status' => 'active',
    ]);
    $foreignStudent = Student::create([
        'name' => 'Other Student',
        'gender' => 'female',
        'status' => 'active',
    ]);

    expect(Gate::forUser($studentUser)->allows('view', $student))->toBeTrue()
        ->and(Gate::forUser($studentUser)->allows('view', $foreignStudent))->toBeFalse();
});

test('guardian account can view linked student profile', function () {
    $tenant = Tenant::create(['name' => 'Guardian Permission Madrasa']);
    $guardian = User::factory()->create(['is_parent_account' => true]);
    $tenant->users()->attach($guardian->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $student = Student::create([
        'name' => 'Guardian Student',
        'gender' => 'male',
        'status' => 'active',
    ]);
    StudentGuardian::create([
        'student_id' => $student->id,
        'user_id' => $guardian->id,
        'name' => 'Linked Guardian',
        'relationship' => 'Father',
        'is_primary' => true,
    ]);

    expect(Gate::forUser($guardian)->allows('view', $student))->toBeTrue();
});

test('madrasa admin can manage financial and academic student actions', function () {
    $tenant = Tenant::create(['name' => 'Admin Permission Madrasa']);
    $admin = User::factory()->create();
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $student = Student::create([
        'name' => 'Managed Student',
        'gender' => 'other',
        'status' => 'active',
    ]);

    expect(Gate::forUser($admin)->allows('manageFees', $student))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('manageExams', $student))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('manageAcademic', $student))->toBeTrue();
});

test('accountants can read students but cannot open write-only admin routes', function () {
    $accountant = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Accountant Read Tenant']);
    $tenant->users()->attach($accountant->id, ['role' => Tenant::ROLE_ACCOUNTANT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create([
        'name' => 'Read Only Student',
        'gender' => 'female',
        'status' => 'active',
        'admission_number' => 'READ-001',
    ]);

    $this->actingAs($accountant)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/students')
            ->where('canManageStudents', false));

    $this->actingAs($accountant)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.show', $student))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/student-readonly-profile')
            ->where('student.name', 'Read Only Student'));

    $this->actingAs($accountant)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.staff.index'))
        ->assertForbidden();

    $this->actingAs($accountant)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.fees.index'))
        ->assertOk();

    $this->actingAs($accountant)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'))
        ->assertForbidden();

    expect(Gate::forUser($accountant)->allows('update', $student))->toBeFalse();
});

test('branch admins may read student records across their tenant', function () {
    $branchAdmin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Tenant-wide Branch Admin']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create([
        'name' => 'Other Branch Student',
        'gender' => 'male',
        'status' => 'active',
        'branch_id' => null,
    ]);

    expect(Gate::forUser($branchAdmin)->allows('view', $student))->toBeTrue();
});
