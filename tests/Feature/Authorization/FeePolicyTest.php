<?php

use App\Models\Fee;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant1 = Tenant::create(['name' => 'Madrasa One']);
    app(TenantContext::class)->initialize(new Collection([$this->tenant1]), $this->tenant1);

    $this->madrasaAdmin = User::factory()->create();
    $this->tenant1->users()->attach($this->madrasaAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->accountant = User::factory()->create();
    $this->tenant1->users()->attach($this->accountant->id, ['role' => Tenant::ROLE_ACCOUNTANT]);

    $this->staff = User::factory()->create();
    $this->tenant1->users()->attach($this->staff->id, ['role' => Tenant::ROLE_STAFF]);

    $this->student = Student::create([
        'tenant_id' => $this->tenant1->id,
        'name' => 'Test Student',
        'admission_number' => 'ADM001',
        'status' => 'active',
    ]);

    $this->fee = Fee::create([
        'tenant_id' => $this->tenant1->id,
        'student_id' => $this->student->id,
        'title' => 'Monthly Fee',
        'amount' => 5000,
        'paid_amount' => 0,
        'status' => 'pending',
        'due_date' => now()->addDays(30),
    ]);

    session(['current_tenant_id' => $this->tenant1->id]);
});

test('FeePolicy: viewAny allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', Fee::class))->toBeTrue();
});

test('FeePolicy: viewAny allows accountant', function () {
    expect(Gate::forUser($this->accountant)->allows('viewAny', Fee::class))->toBeTrue();
});

test('FeePolicy: viewAny denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('viewAny', Fee::class))->toBeFalse();
});

test('FeePolicy: create allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', Fee::class))->toBeTrue();
});

test('FeePolicy: create allows accountant', function () {
    expect(Gate::forUser($this->accountant)->allows('create', Fee::class))->toBeTrue();
});

test('FeePolicy: delete always denies (business rule)', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->fee))->toBeFalse();
    expect(Gate::forUser($this->accountant)->allows('delete', $this->fee))->toBeFalse();
});
