<?php

use App\Models\Branch;
use App\Models\StaffAttendance;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant1 = Tenant::create(['name' => 'Madrasa One']);
    $this->branch = Branch::factory()->create(['tenant_id' => $this->tenant1->id]);

    $this->madrasaAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->madrasaAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->branchAdmin = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->tenant1->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);

    $this->staff = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->tenant1->users()->attach($this->staff->id, ['role' => Tenant::ROLE_STAFF]);

    app(TenantContext::class)->initialize(new Collection([$this->tenant1]), $this->tenant1);
    $this->staffAttendance = StaffAttendance::create([
        'tenant_id' => $this->tenant1->id,
        'user_id' => $this->staff->id,
        'date' => now(),
        'status' => 'present',
        'marked_by' => $this->madrasaAdmin->id,
        'marked_at' => now(),
    ]);

    session(['current_tenant_id' => $this->tenant1->id]);
});

test('StaffAttendancePolicy: viewAny allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', StaffAttendance::class))->toBeTrue();
});

test('StaffAttendancePolicy: viewAny allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('viewAny', StaffAttendance::class))->toBeTrue();
});

test('StaffAttendancePolicy: viewAny denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('viewAny', StaffAttendance::class))->toBeFalse();
});

test('StaffAttendancePolicy: view allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('view', $this->staffAttendance))->toBeTrue();
});

test('StaffAttendancePolicy: create allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', StaffAttendance::class))->toBeTrue();
});

test('StaffAttendancePolicy: create allows branch admin', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('create', StaffAttendance::class))->toBeTrue();
});

test('StaffAttendancePolicy: create denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('create', StaffAttendance::class))->toBeFalse();
});

test('StaffAttendancePolicy: delete allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->staffAttendance))->toBeTrue();
});

test('StaffAttendancePolicy: delete allows branch admin for same branch', function () {
    expect(Gate::forUser($this->branchAdmin)->allows('delete', $this->staffAttendance))->toBeTrue();
});
