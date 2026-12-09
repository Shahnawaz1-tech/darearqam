<?php

use App\Models\Branch;
use App\Models\Madrasa;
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
    $madrasa = Madrasa::factory()->create();
    $branch = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Accountant Branch', 'is_active' => true]);
    $accountant->forceFill(['branch_id' => $branch->id])->save();
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create([
        'name' => 'Read Only Student',
        'gender' => 'female',
        'status' => 'active',
        'admission_number' => 'READ-001',
        'branch_id' => $branch->id,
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

test('branch admins can read and manage only students in their assigned branch', function () {
    $branchAdmin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Branch Restricted Admin']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Branch A', 'is_active' => true]);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Branch B', 'is_active' => true]);
    $branchAdmin->forceFill(['branch_id' => $branchA->id])->save();
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $branchAStudent = Student::create([
        'name' => 'Branch A Student',
        'gender' => 'male',
        'status' => 'active',
        'branch_id' => $branchA->id,
    ]);
    $branchBStudent = Student::create([
        'name' => 'Branch B Student',
        'gender' => 'female',
        'status' => 'active',
        'branch_id' => $branchB->id,
    ]);

    expect(Gate::forUser($branchAdmin)->allows('viewAny', Student::class))->toBeTrue()
        ->and(Gate::forUser($branchAdmin)->allows('view', $branchAStudent))->toBeTrue()
        ->and(Gate::forUser($branchAdmin)->allows('view', $branchBStudent))->toBeFalse()
        ->and(Gate::forUser($branchAdmin)->allows('update', $branchAStudent))->toBeTrue()
        ->and(Gate::forUser($branchAdmin)->allows('update', $branchBStudent))->toBeFalse();

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.index'))
        ->assertOk()
        ->assertSee('Branch A Student')
        ->assertDontSee('Branch B Student');

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.show', $branchBStudent))
        ->assertForbidden();

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.students.update', $branchBStudent), [])
        ->assertForbidden();

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.students.destroy', $branchBStudent))
        ->assertForbidden();

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.promote', $branchBStudent), [])
        ->assertForbidden();
});

test('branch admins without a valid branch assignment fail closed', function () {
    $branchAdmin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Unassigned Branch Admin']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create(['name' => 'Unassigned branch student', 'gender' => 'male', 'status' => 'active']);

    expect(Gate::forUser($branchAdmin)->allows('viewAny', Student::class))->toBeFalse()
        ->and(Gate::forUser($branchAdmin)->allows('view', $student))->toBeFalse();

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.index'))
        ->assertForbidden();
});

test('tenant administrators retain tenant-wide student visibility across branches', function () {
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Tenant Admin Branch Visibility']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $branchAStudent = Student::create(['name' => 'Admin Branch A', 'gender' => 'male', 'status' => 'active', 'branch_id' => null]);
    $branchBStudent = Student::create(['name' => 'Admin Branch B', 'gender' => 'female', 'status' => 'active', 'branch_id' => null]);

    expect(Gate::forUser($admin)->allows('view', $branchAStudent))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $branchBStudent))->toBeTrue();

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.index'))
        ->assertOk()
        ->assertSee('Admin Branch A')
        ->assertSee('Admin Branch B');
});

test('tenant scoped student routes do not resolve another tenants records', function () {
    $admin = User::factory()->create();
    $tenantA = Tenant::create(['name' => 'Student Route Tenant A']);
    $tenantB = Tenant::create(['name' => 'Student Route Tenant B']);
    $tenantA->users()->attach($admin->id, ['role' => Tenant::ROLE_ADMIN]);

    app(TenantContext::class)->initialize(new Collection([$tenantB]), $tenantB);
    $foreignStudent = Student::create(['name' => 'Tenant B Secret', 'gender' => 'female', 'status' => 'active']);
    app(TenantContext::class)->initialize(new Collection([$tenantA]), $tenantA);

    expect(Gate::forUser($admin)->allows('view', $foreignStudent))->toBeFalse();

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenantA->id])
        ->get(route('admin.students.show', $foreignStudent->id))
        ->assertNotFound();
});
