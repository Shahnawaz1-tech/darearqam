<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    // Create tenants
    $this->tenant1 = Tenant::create(['name' => 'Madrasa One']);
    $this->tenant2 = Tenant::create(['name' => 'Madrasa Two']);

    // Create branches
    $this->branch1 = Branch::factory()->create(['tenant_id' => $this->tenant1->id, 'name' => 'Branch A']);
    $this->branch2 = Branch::factory()->create(['tenant_id' => $this->tenant1->id, 'name' => 'Branch B']);

    // Create users with different roles
    $this->madrasaAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->madrasaAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->branchAdmin = User::factory()->create(['branch_id' => $this->branch1->id]);
    $this->tenant1->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);

    $this->accountant = User::factory()->create();
    $this->tenant1->users()->attach($this->accountant->id, ['role' => Tenant::ROLE_ACCOUNTANT]);

    $this->staff = User::factory()->create();
    $this->tenant1->users()->attach($this->staff->id, ['role' => Tenant::ROLE_STAFF]);

    $this->student = User::factory()->create();
    $this->tenant1->users()->attach($this->student->id, ['role' => Tenant::ROLE_STUDENT]);

    // Create classes
    $tenantContext = app(TenantContext::class);
    $tenantContext->initialize(new Collection([$this->tenant1, $this->tenant2]), $this->tenant1);
    $this->class1 = MadrasaClass::create([
        'tenant_id' => $this->tenant1->id,
        'branch_id' => $this->branch1->id,
        'name' => 'Class 1',
        'type' => 'hifz',
        'session' => '2026',
        'is_active' => true,
    ]);

    $this->class2 = MadrasaClass::create([
        'tenant_id' => $this->tenant1->id,
        'branch_id' => $this->branch2->id,
        'name' => 'Class 2',
        'type' => 'nazra',
        'session' => '2026',
        'is_active' => true,
    ]);

    $tenantContext->initialize(new Collection([$this->tenant2]), $this->tenant2);
    $this->otherTenantClass = MadrasaClass::create([
        'tenant_id' => $this->tenant2->id,
        'name' => 'Other Class',
        'type' => 'hifz',
        'session' => '2026',
        'is_active' => true,
    ]);

    // Set current tenant context
    session(['current_tenant_id' => $this->tenant1->id]);
    $tenantContext->initialize(new Collection([$this->tenant1]), $this->tenant1);
});

test('ClassPolicy: viewAny allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', MadrasaClass::class))->toBeTrue();
});

test('ClassPolicy: viewAny allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('viewAny', MadrasaClass::class))->toBeTrue();
});

test('ClassPolicy: viewAny denies accountant', function () {
    expect(Gate::forUser($this->accountant)->allows('viewAny', MadrasaClass::class))->toBeFalse();
});

test('ClassPolicy: viewAny denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('viewAny', MadrasaClass::class))->toBeFalse();
});

test('ClassPolicy: viewAny denies student', function () {
    expect(Gate::forUser($this->student)->allows('viewAny', MadrasaClass::class))->toBeFalse();
});

test('ClassPolicy: view allows madrasa admin for any class in tenant', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->class1))->toBeTrue();
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->class2))->toBeTrue();
});

test('ClassPolicy: view denies cross-tenant access', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->otherTenantClass))->toBeFalse();
});

test('ClassPolicy: view allows branch admin for their branch class', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('view', $this->class1))->toBeTrue();
});

test('ClassPolicy: view denies branch admin for other branch class', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('view', $this->class2))->toBeFalse();
});

test('ClassPolicy: create allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', MadrasaClass::class))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('create', MadrasaClass::class))->toBeFalse();
    expect(Gate::forUser($this->accountant)->allows('create', MadrasaClass::class))->toBeFalse();
});

test('ClassPolicy: update allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('update', $this->class1))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('update', $this->class1))->toBeFalse();
});

test('ClassPolicy: update denies cross-tenant modification', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('update', $this->otherTenantClass))->toBeFalse();
});

test('ClassPolicy: delete allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->class1))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('delete', $this->class1))->toBeFalse();
});

test('ClassPolicy: delete denies cross-tenant deletion', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->otherTenantClass))->toBeFalse();
});
