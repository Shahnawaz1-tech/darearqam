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

    $this->branch1 = Branch::factory()->create(['tenant_id' => $this->tenant1->id]);
    $this->branch2 = Branch::factory()->create(['tenant_id' => $this->tenant1->id]);
    $this->otherTenantBranch = Branch::factory()->create(['tenant_id' => $this->tenant2->id]);

    $this->madrasaAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->madrasaAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->branchAdmin = User::factory()->create(['branch_id' => $this->branch1->id]);
    $this->tenant1->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);

    session(['current_tenant_id' => $this->tenant1->id]);
    app(TenantContext::class)->initialize(new Collection([$this->tenant1]), $this->tenant1);
});

test('BranchPolicy: viewAny allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', Branch::class))->toBeTrue();
});

test('BranchPolicy: viewAny allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('viewAny', Branch::class))->toBeTrue();
});

test('BranchPolicy: view allows madrasa admin for any branch', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->branch1))->toBeTrue();
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->branch2))->toBeTrue();
});

test('BranchPolicy: view denies cross-tenant access', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->otherTenantBranch))->toBeFalse();
});

test('BranchPolicy: view allows branch admin for their own branch', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('view', $this->branch1))->toBeTrue();
});

test('BranchPolicy: view denies branch admin for other branches', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('view', $this->branch2))->toBeFalse();
});

test('BranchPolicy: create allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', Branch::class))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('create', Branch::class))->toBeFalse();
});

test('BranchPolicy: update allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('update', $this->branch1))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('update', $this->branch1))->toBeFalse();
});

test('BranchPolicy: delete allows only madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->branch1))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('delete', $this->branch1))->toBeFalse();
});
