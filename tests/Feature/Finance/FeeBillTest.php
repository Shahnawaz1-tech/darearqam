<?php

use App\Models\Branch;
use App\Models\FinanceAuditLog;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\Tenant;
use App\Services\DemoDataService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->student = $this->mine['main']['student'];
    openAs($this->mine['accountant'], $this->mine['tenant']);
});

test('a second bill for the same month is refused, on the form and in the database', function (): void {
    $form = ['student_id' => $this->student->id, 'title' => 'December', 'amount' => 1500, 'month' => '2026-12', 'due_date' => '2026-12-10'];
    $this->post(route('admin.fees.store'), $form)->assertSessionHasNoErrors();
    $this->post(route('admin.fees.store'), $form)->assertSessionHasErrors('month');

    $bill = StudentFeeInvoice::sole();
    expect($bill)->invoice_number->toBe('CH-000001')->total->toBe(1500)->branch_id->toBe($this->mine['main']['branch']->id)
        ->created_by_name->toBe($this->mine['accountant']->name);

    $copy = ['tenant_id' => $bill->tenant_id, 'student_id' => $bill->student_id, 'charge_key' => $bill->charge_key, 'invoice_number' => 'X', 'title' => 'X', 'subtotal' => 1, 'total' => 1];
    expect(fn () => DB::table('student_fee_invoices')->insert($copy))->toThrow(QueryException::class);

    // Without a month it is an extra charge, such as books, and may repeat.
    $this->post(route('admin.fees.store'), [...$form, 'month' => null])->assertSessionHasNoErrors();
    $this->post(route('admin.fees.store'), [...$form, 'month' => null])->assertSessionHasNoErrors();
    expect(StudentFeeInvoice::count())->toBe(3);
});

test('the bill form refuses a wrong month, amount and student', function (): void {
    $other = moneyMadrasa('Other');
    openAs($this->mine['accountant'], $this->mine['tenant']);
    $form = ['student_id' => $this->student->id, 'title' => 'Fee', 'amount' => 100];

    foreach (['next month', '2026-13', '2062-01', '2020-01'] as $month) {
        $this->post(route('admin.fees.store'), [...$form, 'month' => $month])->assertSessionHasErrors('month');
    }
    foreach ([0, -5, 12.5, 100_000_001] as $amount) {
        $this->post(route('admin.fees.store'), [...$form, 'amount' => $amount])->assertSessionHasErrors('amount');
    }
    $this->post(route('admin.fees.store'), [...$form, 'student_id' => $other['main']['student']->id])->assertSessionHasErrors('student_id');
    expect(StudentFeeInvoice::withoutGlobalScopes()->count())->toBe(0);
});

test('one form sent twice is one payment', function (): void {
    $bill = billFor($this->student, $this->mine['owner'], 1000);
    $form = paymentForm(400);

    $this->post(route('admin.fees.payments.store', $bill), $form)->assertSessionHasNoErrors()->assertSessionHas('receipt');
    $this->post(route('admin.fees.payments.store', $bill), $form)->assertSessionHasNoErrors();
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(600))->assertSessionHasNoErrors();
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(1))->assertSessionHasErrors('amount');

    expect($bill->fresh())->paid_amount->toBe(1000)->status->toBe('paid')
        ->and(StudentFeePayment::orderBy('id')->pluck('receipt_number')->all())->toBe(['R-000001', 'R-000002']);
});

test('a payment cannot be dated in the future', function (): void {
    $bill = billFor($this->student, $this->mine['owner']);

    $this->post(route('admin.fees.payments.store', $bill), paymentForm(100, ['paid_at' => '2026-12-21']))->assertSessionHasErrors('paid_at');
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(100, ['paid_at' => '2027-12-20']))->assertSessionHasErrors('paid_at');
    $this->post(route('admin.fees.payments.store', $bill), [...paymentForm(100), 'request_key' => null])->assertSessionHasErrors('request_key');
    expect(StudentFeePayment::count())->toBe(0);
});

test('one amount pays the oldest bills first, on one receipt', function (): void {
    $new = billFor($this->student, $this->mine['owner'], 1000, '2026-12', '2026-12-10');
    $old = billFor($this->student, $this->mine['owner'], 1000, '2026-11', '2026-11-10');
    $form = paymentForm(1500);
    $url = route('admin.fees.students.payments.store', $this->student);

    $this->post($url, [...$form, 'amount' => 2001])->assertSessionHasErrors('amount');
    $this->post($url, $form)->assertSessionHasNoErrors();
    $this->post($url, $form)->assertSessionHasNoErrors();

    expect($old->fresh()->balance)->toBe(0)->and($new->fresh()->balance)->toBe(500)->and(StudentFeePayment::count())->toBe(2);
    $this->get(session('receipt'))->assertOk()->assertSee('R-000001')->assertSee('R-000002')->assertSee('Rs 1,500')->assertSee('Rs 500');
});

test('part-paid bills count as late everywhere', function (): void {
    $late = billFor($this->student, $this->mine['owner'], 1000, '2026-11', '2026-11-10');
    billFor($this->student, $this->mine['owner'], 700, '2026-10', '2026-10-10');
    billFor($this->student, $this->mine['owner'], 900, '2026-12', '2026-12-25');
    $this->post(route('admin.fees.payments.store', $late), paymentForm(400));

    $this->get(route('admin.fees.index', ['status' => 'overdue']))->assertInertia(fn (Assert $page) => $page
        ->has('bills.data', 2)->where('summary', ['billed' => 2600, 'paid' => 400, 'owed' => 2200, 'lateBills' => 2, 'lateAmount' => 1300]));

    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.feeTotal', 900)->where('stats.feeOutstanding', 2200)->where('stats.overdueCount', 2)->where('stats.overdueAmount', 1300));
    $this->get(route('admin.reports.index'))->assertInertia(fn (Assert $page) => $page->where('stats.overdueCount', 2));
});

test('the accountant takes and prints but does not approve', function (): void {
    $bill = billFor($this->student, $this->mine['owner'], 1000);
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(400))->assertSessionHasNoErrors();
    $payment = StudentFeePayment::sole();
    $change = ['amount' => 100, 'reason' => 'Asked by the family', 'request_key' => (string) Str::uuid()];

    $this->get(route('admin.documents.fee-vouchers.print', $bill))->assertOk()->assertSee('CH-000001');
    $this->get(route('admin.documents.fee-receipts.print', $payment))->assertOk()->assertSee('R-000001');
    $this->get(route('admin.fees.show', $bill))->assertInertia(fn (Assert $page) => $page->where('canApprove', false)->has('payments', 1));

    $this->post(route('admin.fees.discounts.store', $bill), $change)->assertForbidden();
    $this->post(route('admin.fees.payments.reverse', $payment), $change)->assertForbidden();
    $this->post(route('admin.fees.cancel', $bill), ['reason' => 'Not needed'])->assertForbidden();
    // A smaller amount is a concession by another name.
    $this->patch(route('admin.fees.update', $bill), ['title' => 'Fee', 'amount' => 500])->assertForbidden();
    $this->patch(route('admin.fees.update', $bill), ['title' => 'Exam fee', 'amount' => 1000, 'due_date' => '2026-12-31'])->assertSessionHasNoErrors();

    expect($bill->fresh())->title->toBe('Exam fee')->balance->toBe(600);
});

test('an approver takes money off, puts it back, reverses and cancels, and the history shows it', function (string $who): void {
    $approver = $who === 'owner' ? $this->mine['owner'] : $this->mine['main']['admin'];
    openAs($approver, $this->mine['tenant']);
    $bill = billFor($this->student, $approver, 1000, '2026-12');
    $change = fn (int $amount): array => ['amount' => $amount, 'reason' => 'Checked with the office', 'request_key' => (string) Str::uuid()];

    $this->post(route('admin.fees.discounts.store', $bill), $twice = $change(300))->assertSessionHasNoErrors();
    $this->post(route('admin.fees.discounts.store', $bill), $twice)->assertSessionHasNoErrors();
    expect($bill->fresh())->total->toBe(700);
    $this->post(route('admin.fees.discounts.store', $bill), $change(701))->assertSessionHasErrors('amount');
    $this->post(route('admin.fees.discounts.cancel', $bill->discounts()->sole()), ['reason' => 'Given by mistake'])->assertSessionHasNoErrors();
    expect($bill->fresh())->total->toBe(1000)->discount_amount->toBe(0);

    $this->post(route('admin.fees.payments.store', $bill), paymentForm(1000));
    $this->post(route('admin.fees.cancel', $bill), ['reason' => 'Wrong student'])->assertSessionHasErrors('reason');
    $payment = StudentFeePayment::sole();
    $this->post(route('admin.fees.payments.reverse', $payment), $change(1001))->assertSessionHasErrors('amount');
    $this->post(route('admin.fees.payments.reverse', $payment), $twice = $change(1000))->assertSessionHasNoErrors();
    $this->post(route('admin.fees.payments.reverse', $payment), $twice)->assertSessionHasNoErrors();
    expect($bill->fresh())->status->toBe('pending')->paid_amount->toBe(0)->and($payment->reversals()->sole()->reversed_on->toDateString())->toBe('2026-12-20');

    $this->post(route('admin.fees.cancel', $bill), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('admin.fees.cancel', $bill), ['reason' => 'Wrong student'])->assertSessionHasNoErrors();
    expect($bill->fresh())->status->toBe('cancelled')->balance->toBe(0)->cancelled_by_name->toBe($approver->name);
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(10))->assertSessionHasErrors('message');

    // The month is free again for a correct bill.
    billFor($this->student, $approver, 1200, '2026-12');
    $this->get(route('admin.fees.show', $bill))->assertInertia(fn (Assert $page) => $page
        ->where('canApprove', true)
        ->where('history', fn ($history) => $history->pluck('action')->all() === ['bill.cancelled', 'payment.reversed', 'payment.received', 'discount.cancelled', 'discount.given', 'bill.created']));
})->with(['owner', 'branch admin']);

test('nobody reaches a bill of another branch or madrasa', function (): void {
    $bill = billFor($this->mine['second']['student'], $this->mine['owner'], 1000);
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(400));
    $payment = StudentFeePayment::sole();
    $other = moneyMadrasa('Other');
    $change = ['amount' => 100, 'reason' => 'Trying another place', 'request_key' => (string) Str::uuid()];

    $attempts = fn (): array => [
        $this->get(route('admin.fees.show', $bill)),
        $this->patch(route('admin.fees.update', $bill), ['title' => 'Fee', 'amount' => 1000]),
        $this->post(route('admin.fees.payments.store', $bill), paymentForm(100)),
        $this->post(route('admin.fees.students.payments.store', $this->mine['second']['student']), paymentForm(100)),
        $this->post(route('admin.fees.discounts.store', $bill), $change),
        $this->post(route('admin.fees.payments.reverse', $payment), $change),
        $this->post(route('admin.fees.cancel', $bill), ['reason' => 'Trying another place']),
        $this->get(route('admin.documents.fee-vouchers.print', $bill)),
        $this->get(route('admin.documents.fee-receipts.print', $payment)),
    ];

    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    foreach ($attempts() as $response) {
        $response->assertForbidden();
    }
    $this->post(route('admin.fees.store'), ['student_id' => $bill->student_id, 'title' => 'Fee', 'amount' => 5])->assertForbidden();
    $this->get(route('admin.fees.index'))->assertInertia(fn (Assert $page) => $page->has('bills.data', 0)->where('summary.billed', 0)->has('branches', 0));
    expect($this->get(route('admin.fees.export'))->assertOk()->streamedContent())->not->toContain('CH-000001');

    openAs($other['owner'], $other['tenant']);
    foreach ($attempts() as $response) {
        $response->assertNotFound();
    }
    expect(StudentFeePayment::withoutGlobalScopes()->count())->toBe(1);
});

test('other roles cannot open the fee pages', function (string $role): void {
    $bill = billFor($this->student, $this->mine['owner']);
    openAs(member($this->mine['tenant'], $role), $this->mine['tenant']);

    $this->get(route('admin.fees.index'))->assertForbidden();
    $this->get(route('admin.fees.show', $bill))->assertForbidden();
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(10))->assertForbidden();
    $this->get(route('admin.documents.fee-vouchers.print', $bill))->assertForbidden();
})->with([Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_COMPUTER_OPERATOR]);

test('money records outlive the student and the person who made them', function (): void {
    $bill = billFor($this->student, $this->mine['owner'], 1000);
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(400));
    $name = $this->mine['accountant']->name;
    $payment = StudentFeePayment::sole();

    expect(fn () => $payment->delete())->toThrow(LogicException::class)
        ->and(fn () => $bill->delete())->toThrow(LogicException::class)
        ->and(fn () => FinanceAuditLog::query()->firstOrFail()->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::transaction(fn () => Student::whereKey($this->student->id)->forceDelete()))->toThrow(QueryException::class);

    $this->mine['accountant']->delete();
    expect($payment->fresh())->recorded_by->toBeNull()->recorded_by_name->toBe($name);

    $this->student->delete();
    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->get(route('admin.fees.index'))->assertInertia(fn (Assert $page) => $page->where('bills.data.0.student.name', $this->student->name));
    $this->get(route('admin.fees.show', $bill))->assertOk();
});

test('removing demo data leaves money that was entered by hand', function (): void {
    $demo = fn (string $name) => tap(Student::create(['name' => $name, 'status' => 'active']), fn (Student $student) => $student->forceFill(['is_demo' => true])->save());
    $kept = $demo('Demo with real money');
    $gone = $demo('Demo only');
    foreach ([$kept, $gone] as $student) {
        $bill = billFor($student, $this->mine['owner'], 1000);
        $bill->forceFill(['is_demo' => true])->save();
    }
    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->post(route('admin.fees.payments.store', $kept->feeInvoices()->sole()), paymentForm(100))->assertSessionHasNoErrors();

    app(DemoDataService::class)->remove($this->mine['owner']);

    expect(Student::whereKey($kept->id)->exists())->toBeTrue()
        ->and(Student::withTrashed()->whereKey($gone->id)->exists())->toBeFalse()
        ->and(StudentFeePayment::count())->toBe(1);
});

test('demo data makes bills whose figures add up, and removes them again', function (): void {
    app(DemoDataService::class)->generate($this->mine['owner']);

    $bills = StudentFeeInvoice::where('is_demo', true)->withSum('payments', 'amount')->get();
    expect($bills)->not->toBeEmpty();
    foreach ($bills as $bill) {
        expect((int) $bill->getAttribute('payments_sum_amount'))->toBe($bill->paid_amount)->and($bill->total)->toBeLessThan(10_000);
    }

    app(DemoDataService::class)->remove($this->mine['owner']);
    expect(StudentFeeInvoice::count())->toBe(0)->and(StudentFeePayment::count())->toBe(0)->and(Student::where('is_demo', true)->count())->toBe(0);
});

test('old double bills are pointed out and nothing is changed', function (): void {
    billFor($this->student, $this->mine['owner'], 1000, '2026-11');
    StudentFeeInvoice::create(['student_id' => $this->student->id, 'invoice_number' => 'INV-OLD', 'title' => 'Again', 'subtotal' => 1000, 'total' => 1000, 'billing_month' => '2026-11']);
    billFor($this->student, $this->mine['owner'], 1000, '2026-12');

    $this->get(route('admin.fees.index', ['doubles' => 1]))->assertInertia(fn (Assert $page) => $page->where('doubles', 1)->has('bills.data', 2));
});

test('the list finds bills by name, number, month, class and status', function (): void {
    billFor($this->student, $this->mine['owner'], 1000, '2026-11');
    billFor($this->mine['second']['student'], $this->mine['owner'], 700, '2026-12');

    foreach ([
        ['search' => 'Mine main'], ['search' => 'CH-000001'], ['month' => '2026-11'],
        ['class_id' => $this->mine['main']['class']->id], ['branch_id' => $this->mine['main']['branch']->id],
    ] as $filter) {
        $this->get(route('admin.fees.index', $filter))->assertInertia(fn (Assert $page) => $page->has('bills.data', 1)->where('bills.data.0.number', 'CH-000001'));
    }
    $this->get(route('admin.fees.index', ['search' => '100%', 'status' => 'nonsense', 'month' => 'x', 'class_id' => 'x']))
        ->assertInertia(fn (Assert $page) => $page->has('bills.data', 0)->where('filters.status', '')->where('filters.month', ''));
    $this->get(route('admin.fees.index', ['status' => 'paid']))->assertInertia(fn (Assert $page) => $page->has('bills.data', 0)->where('summary.billed', 1700));
    expect($this->get(route('admin.fees.export', ['month' => '2026-12']))->streamedContent())->toContain('CH-000002')->not->toContain('CH-000001');
});

test('a branch with money records is kept', function (): void {
    $empty = Branch::factory()->create(['madrasa_id' => $this->mine['main']['branch']->madrasa_id, 'tenant_id' => $this->mine['tenant']->id]);
    $bill = billFor($this->student, $this->mine['owner']);
    // Everything else has moved out; only the bill still names the branch.
    $bill->forceFill(['branch_id' => $empty->id])->save();
    openAs($this->mine['owner'], $this->mine['tenant']);

    $this->delete(route('admin.branches.destroy', $empty))->assertSessionHasErrors();
    expect(Branch::whereKey($empty->id)->exists())->toBeTrue();
});
