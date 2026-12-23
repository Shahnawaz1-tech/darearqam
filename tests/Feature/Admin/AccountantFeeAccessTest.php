<?php

use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/** A madrasa with two branches and one student fee in each. */
function feeMadrasa(string $name): array
{
    $tenant = Tenant::create(['name' => $name]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $parent = Madrasa::create(['name' => $name, 'slug' => str($name)->slug()]);
    $data = ['tenant' => $tenant];

    foreach (['main', 'second'] as $key) {
        $branch = Branch::factory()->create(['madrasa_id' => $parent->id, 'tenant_id' => $tenant->id]);
        $student = Student::create(['name' => "$name $key", 'status' => 'active', 'branch_id' => $branch->id]);
        $invoice = StudentFeeInvoice::create([
            'student_id' => $student->id, 'branch_id' => $branch->id, 'invoice_number' => "INV-{$student->id}",
            'title' => "$name $key fee", 'subtotal' => 1000, 'discount_amount' => 0, 'late_fee' => 0, 'total' => 1000, 'status' => 'pending',
        ]);
        $data[$key] = compact('branch', 'student', 'invoice');
    }

    return $data;
}

function accountantOf(Tenant $tenant, ?int $branchId = null): User
{
    $accountant = User::factory()->create();
    $tenant->users()->attach($accountant->id, ['role' => Tenant::ROLE_ACCOUNTANT, 'branch_id' => $branchId]);

    return $accountant;
}

$payment = ['amount' => 400, 'paid_at' => '2026-12-22', 'method' => 'cash', 'request_key' => '7f1f4f54-6a0e-4d8b-9a51-0f0a9f1f7a11'];

test('an accountant without a branch works for the whole madrasa and no further', function () use ($payment) {
    $other = feeMadrasa('Other');
    $mine = feeMadrasa('Mine');
    $this->actingAs(accountantOf($mine['tenant']))->withSession(['current_tenant_id' => $mine['tenant']->id]);

    $this->get(route('admin.fees.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('bills.data', 2)->where('summary.billed', 2000));
    $this->post(route('admin.fees.payments.store', $mine['second']['invoice']->id), $payment)->assertRedirect();
    $this->post(route('admin.fees.payments.store', $other['main']['invoice']->id), $payment)->assertNotFound();

    $this->assertDatabaseHas('student_fee_payments', ['invoice_id' => $mine['second']['invoice']->id, 'amount' => 400]);
    $this->assertDatabaseCount('student_fee_payments', 1);
});

test('an accountant with a branch is limited to that branch', function () use ($payment) {
    $mine = feeMadrasa('Limited');
    $this->actingAs(accountantOf($mine['tenant'], $mine['main']['branch']->id))->withSession(['current_tenant_id' => $mine['tenant']->id]);

    $this->get(route('admin.fees.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('bills.data', 1)->where('bills.data.0.title', 'Limited main fee')->where('summary.billed', 1000));
    $this->post(route('admin.fees.payments.store', $mine['second']['invoice']->id), $payment)->assertForbidden();

    $this->assertDatabaseCount('student_fee_payments', 0);
});

test('a branch from another madrasa never widens an accountant', function () {
    $other = feeMadrasa('Elsewhere');
    $mine = feeMadrasa('Here');
    $this->actingAs(accountantOf($mine['tenant'], $other['main']['branch']->id))->withSession(['current_tenant_id' => $mine['tenant']->id]);

    $this->get(route('admin.fees.index'))->assertForbidden();
});
