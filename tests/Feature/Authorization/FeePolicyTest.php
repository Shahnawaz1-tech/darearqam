<?php

use App\Models\Student;
use App\Models\StudentFeeInvoice;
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

    $this->fee = StudentFeeInvoice::create([
        'student_id' => $this->student->id,
        'invoice_number' => 'CH-000001',
        'title' => 'Monthly Fee',
        'subtotal' => 5000,
        'total' => 5000,
        'due_date' => now()->addDays(30),
    ]);

    session(['current_tenant_id' => $this->tenant1->id]);
});

test('FeePolicy: viewAny allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('viewAny', StudentFeeInvoice::class))->toBeTrue();
});

test('FeePolicy: viewAny allows accountant', function () {
    expect(Gate::forUser($this->accountant)->allows('viewAny', StudentFeeInvoice::class))->toBeTrue();
});

test('FeePolicy: viewAny denies staff', function () {
    expect(Gate::forUser($this->staff)->allows('viewAny', StudentFeeInvoice::class))->toBeFalse();
});

test('FeePolicy: create allows madrasa admin', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('create', StudentFeeInvoice::class))->toBeTrue();
});

test('FeePolicy: create allows accountant', function () {
    expect(Gate::forUser($this->accountant)->allows('create', StudentFeeInvoice::class))->toBeTrue();
});

test('FeePolicy: delete always denies (business rule)', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('delete', $this->fee))->toBeFalse();
    expect(Gate::forUser($this->accountant)->allows('delete', $this->fee))->toBeFalse();
});

test('FeePolicy: only an approver may cancel, reverse or take money off', function () {
    expect(Gate::forUser($this->madrasaAdmin)->allows('approve', $this->fee))->toBeTrue()
        ->and(Gate::forUser($this->accountant)->allows('recordPayment', $this->fee))->toBeTrue()
        ->and(Gate::forUser($this->accountant)->allows('approve', $this->fee))->toBeFalse()
        ->and(Gate::forUser($this->staff)->allows('approve', $this->fee))->toBeFalse();
});
