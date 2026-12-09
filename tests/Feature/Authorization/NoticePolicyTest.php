<?php

use App\Models\Notice;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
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

    $tenantContext = app(TenantContext::class);
    $tenantContext->initialize(new Collection([$this->tenant1]), $this->tenant1);
    $this->notice = Notice::create([
        'tenant_id' => $this->tenant1->id,
        'title' => 'Important Notice',
        'body' => 'Notice content',
        'type' => 'general',
        'is_published' => true,
        'created_by' => $this->branchAdmin->id,
    ]);

    $tenantContext->initialize(new Collection([$this->tenant2]), $this->tenant2);
    $this->otherTenantNotice = Notice::create([
        'tenant_id' => $this->tenant2->id,
        'title' => 'Other Notice',
        'body' => 'Other content',
        'type' => 'general',
        'is_published' => true,
        'created_by' => $this->madrasaAdmin->id,
    ]);

    session(['current_tenant_id' => $this->tenant1->id]);
    $tenantContext->initialize(new Collection([$this->tenant1]), $this->tenant1);
});

test('NoticePolicy: viewAny allows all tenant members', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', Notice::class))->toBeTrue();
    expect(Gate::forUser($this->branchAdmin)->allows('viewAny', Notice::class))->toBeTrue();
    expect(Gate::forUser($this->staff)->allows('viewAny', Notice::class))->toBeTrue();
});

test('NoticePolicy: view allows all tenant members', function () {
    expect(Gate::forUser($this->staff)->allows('view', $this->notice))->toBeTrue();
});

test('NoticePolicy: view denies cross-tenant access', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->otherTenantNotice))->toBeFalse();
});

test('NoticePolicy: create allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', Notice::class))->toBeTrue();
});

test('NoticePolicy: create allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('create', Notice::class))->toBeTrue();
});

test('NoticePolicy: create denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('create', Notice::class))->toBeFalse();
});

test('NoticePolicy: update allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('update', $this->notice))->toBeTrue();
});

test('NoticePolicy: update allows creator', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('update', $this->notice))->toBeTrue();
});

test('NoticePolicy: update denies non-creator', function () {
    expect(Gate::forUser($this->staff)->allows('update', $this->notice))->toBeFalse();
});

test('NoticePolicy: delete allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->notice))->toBeTrue();
});

test('NoticePolicy: delete allows creator', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('delete', $this->notice))->toBeTrue();
});
