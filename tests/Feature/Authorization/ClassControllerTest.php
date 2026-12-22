<?php

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

beforeEach(function () {
    $this->tenant = Tenant::create(['name' => 'Test Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$this->tenant]), $this->tenant);
    $this->department = AdmissionDepartment::create(['name' => 'Hifz', 'code' => 'HIFZ']);
    $this->branch = Branch::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->academicSession = AcademicSession::create([
        'name' => '2026',
        'code' => '2026',
        'starts_at' => '2026-01-01',
        'ends_at' => '2026-12-31',
        'is_current' => true,
        'is_active' => true,
    ]);

    $this->admin = User::factory()->create();
    $this->tenant->users()->attach($this->admin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->branchAdmin = User::factory()->create();
    $this->tenant->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);

    $this->accountant = User::factory()->create();
    $this->tenant->users()->attach($this->accountant->id, ['role' => Tenant::ROLE_ACCOUNTANT]);

    $this->class = MadrasaClass::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Test Class',
        'type' => 'hifz',
        'department_id' => $this->department->id,
        'session' => '2026',
        'is_active' => true,
    ]);
});

test('ClassController: index returns 403 for unauthorized users', function () {
    $this->actingAs($this->accountant)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->get(route('admin.classes.index'))
        ->assertForbidden();
});

test('ClassController: index allows madrasa admin', function () {
    $this->actingAs($this->admin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->get(route('admin.classes.index'))
        ->assertOk();
});

test('ClassController: store returns 403 for branch admins', function () {
    $this->actingAs($this->branchAdmin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->post(route('admin.classes.store'), [
            'name' => 'New Class',
            'type' => 'hifz',
            'department_id' => $this->department->id,
            'academic_session_id' => $this->academicSession->id,
            'is_active' => true,
        ])
        ->assertForbidden();
});

test('ClassController: store allows madrasa admin', function () {
    $this->actingAs($this->admin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->post(route('admin.classes.store'), [
            'name' => 'New Class',
            'type' => 'hifz',
            'department_id' => $this->department->id,
            'academic_session_id' => $this->academicSession->id,
            'is_active' => true,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('classes', ['name' => 'New Class']);
});

test('ClassController: stores a class assigned to a branch', function () {
    $this->actingAs($this->admin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->post(route('admin.classes.store'), [
            'name' => 'Branch Class',
            'type' => 'hifz',
            'department_id' => $this->department->id,
            'academic_session_id' => $this->academicSession->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('classes', [
        'name' => 'Branch Class',
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
    ]);
});

test('ClassController: rejects a branch from another tenant', function () {
    $otherTenant = Tenant::create(['name' => 'Other Madrasa']);
    $otherBranch = Branch::factory()->create(['tenant_id' => $otherTenant->id]);

    $this->actingAs($this->admin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->post(route('admin.classes.store'), [
            'name' => 'Invalid Branch Class',
            'type' => 'hifz',
            'department_id' => $this->department->id,
            'academic_session_id' => $this->academicSession->id,
            'branch_id' => $otherBranch->id,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('branch_id');

    $this->assertDatabaseMissing('classes', ['name' => 'Invalid Branch Class']);
});

test('ClassController: update returns 403 for unauthorized users', function () {
    $this->actingAs($this->branchAdmin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->patch(route('admin.classes.update', $this->class), [
            'name' => 'Updated Class',
            'type' => 'hifz',
            'department_id' => $this->department->id,
            'academic_session_id' => $this->academicSession->id,
            'is_active' => true,
        ])
        ->assertForbidden();
});

test('ClassController: destroy returns 403 for unauthorized users', function () {
    $this->actingAs($this->branchAdmin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->delete(route('admin.classes.destroy', $this->class))
        ->assertForbidden();
});

test('ClassController: authorized admin access works (preservation)', function () {
    $this->actingAs($this->admin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->patch(route('admin.classes.update', $this->class), [
            'name' => 'Updated Class',
            'type' => 'hifz',
            'department_id' => $this->department->id,
            'academic_session_id' => $this->academicSession->id,
            'is_active' => true,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('classes', ['name' => 'Updated Class']);
});
