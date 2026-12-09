<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant1 = Tenant::create(['name' => 'Madrasa One']);
    $this->tenant2 = Tenant::create(['name' => 'Madrasa Two']);
    $this->branch = Branch::factory()->create(['tenant_id' => $this->tenant1->id]);

    $this->madrasaAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->madrasaAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->branchAdmin = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->tenant1->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);

    $this->staff = User::factory()->create();
    $this->tenant1->users()->attach($this->staff->id, ['role' => Tenant::ROLE_STAFF]);

    $this->otherTenantStaff = User::factory()->create();
    $this->tenant2->users()->attach($this->otherTenantStaff->id, ['role' => Tenant::ROLE_STAFF]);

    session(['current_tenant_id' => $this->tenant1->id]);
    app(TenantContext::class)->initialize(new Collection([$this->tenant1, $this->tenant2]), $this->tenant1);
});

test('StaffPolicy: viewAny allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', User::class))->toBeTrue();
});

test('StaffPolicy: viewAny allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('viewAny', User::class))->toBeTrue();
});

test('StaffPolicy: viewAny denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('viewAny', User::class))->toBeFalse();
});

test('StaffPolicy: view allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->staff))->toBeTrue();
});

test('StaffPolicy: view denies cross-tenant staff access', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->otherTenantStaff))->toBeFalse();
});

test('StaffPolicy: create allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', User::class))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('create', User::class))->toBeFalse();
});

test('StaffPolicy: update allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('update', $this->staff))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('update', $this->staff))->toBeFalse();
});

test('StaffPolicy: delete allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->staff))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('delete', $this->staff))->toBeFalse();
});

test('StaffPolicy: assignClasses allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('assignClasses', $this->staff))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('assignClasses', $this->staff))->toBeFalse();
});
