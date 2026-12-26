<?php

use App\Models\Plan;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlanRefund;
use App\Models\PlatformAccount;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanMoneyNotification;
use App\Services\MadrasaSubscriptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    Storage::fake('private');
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(8, 0));
    $this->platform = User::factory()->create(['name' => 'Platform Owner']);
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->plan = Plan::create(['name' => 'Basic', 'monthly_price' => 5000, 'yearly_price' => 50000, 'is_active' => true]);
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->forceFill(['plan_id' => $this->plan->id, 'access_ends_on' => '2026-12-31'])->save();
    app(MadrasaSubscriptions::class)->begin($this->madrasa, $this->platform);
    $this->owner = User::factory()->create(['name' => 'Abdullah']);
    $this->madrasa->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
    $this->actingAs($this->platform);
});

/** @param array<string, mixed> $changes */
function writeInvoice(Tenant $madrasa, array $changes = []): TestResponse
{
    return test()->post(route('platform.madrasas.invoices.store', $madrasa), [
        'title' => 'Basic', 'period_from' => '2027-01-01', 'period_to' => '2027-01-31', 'amount' => 5000,
        'issued_on' => '2026-12-25', 'due_on' => '2027-01-01', 'note' => '', 'request_key' => (string) Str::uuid(), ...$changes,
    ]);
}

/** @param array<string, mixed> $changes */
function writePayment(Tenant $madrasa, array $changes = []): TestResponse
{
    return test()->post(route('platform.madrasas.payments.store', $madrasa), [
        'amount' => 5000, 'paid_on' => '2026-12-25', 'method' => 'bank', 'reference' => '', 'note' => '',
        'access_ends_on' => '', 'invoice_id' => '', 'request_key' => (string) Str::uuid(), ...$changes,
    ]);
}

/** @param array<string, mixed> $changes a payment the madrasa sent */
function sentPayment(Tenant $madrasa, User $owner, array $changes = []): PlanPayment
{
    return PlanPayment::query()->create([
        'tenant_id' => $madrasa->id, 'amount' => 5000, 'paid_on' => '2026-12-24', 'method' => 'mobile', 'reference' => 'JC-1',
        'request_key' => (string) Str::uuid(), 'recorded_by' => $owner->id, 'recorded_by_name' => $owner->name,
        'state' => PlanPayment::WAITING, 'from_madrasa' => true, ...$changes,
    ]);
}

/** @param array<string, mixed> $changes */
function payBack(PlanPayment $payment, array $changes = []): TestResponse
{
    return test()->post(route('platform.payments.refund', $payment), [
        'amount' => 2000, 'refunded_on' => '2026-12-25', 'method' => 'bank', 'reference' => 'BACK-1',
        'reason' => 'Paid twice by mistake', 'request_key' => (string) Str::uuid(), ...$changes,
    ]);
}

test('an invoice is written, told to the owner and logged, and the plan stays as it was', function () {
    writeInvoice($this->madrasa)->assertSessionHasNoErrors()->assertSessionHas('success');

    $invoice = PlanInvoice::query()->sole();
    expect($invoice->tenant_id)->toBe($this->madrasa->id)
        ->and($invoice->number())->toBe('INV-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT))
        ->and($invoice->created_by_name)->toBe('Platform Owner')
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31')
        ->and(Subscription::query()->count())->toBe(1)
        ->and(PlatformAuditLog::query()->where('action', 'invoice_created')->sole()->note)->toBe("{$invoice->number()} · Rs 5,000");
    Notification::assertSentTo($this->owner, PlanMoneyNotification::class, fn ($mail) => $mail->event === 'invoice');

    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('owed', 5000)->has('invoices.data', 1)->where('invoices.data.0.status', 'pending')
        ->where('invoices.data.0.left', 5000)->where('invoices.data.0.late', false)
        ->where('openInvoices.0.suggested', '2027-01-31')->where('suggestedEnd', '2027-01-31'));
    $this->get(route('platform.invoices.index'))->assertInertia(fn (Assert $page) => $page
        ->component('platform/invoices')->where('owed', 5000)->where('late', 0)->where('rows.data.0.madrasa.name', 'North Madrasa'));
});

test('the same invoice form sent twice is one invoice and one email', function () {
    $key = (string) Str::uuid();
    writeInvoice($this->madrasa, ['request_key' => $key])->assertSessionHasNoErrors();
    writeInvoice($this->madrasa, ['request_key' => $key, 'amount' => 9000])->assertSessionHasNoErrors();

    expect(PlanInvoice::query()->sole()->amount)->toBe(5000);
    Notification::assertSentToTimes($this->owner, PlanMoneyNotification::class, 1);
});

test('a wrong invoice form saves nothing', function (string $field, mixed $value) {
    writeInvoice($this->madrasa, [$field => $value])->assertSessionHasErrors($field);
    expect(PlanInvoice::query()->exists())->toBeFalse();
})->with([
    'nothing it is for' => ['title', ''],
    'no amount' => ['amount', ''],
    'zero' => ['amount', 0],
    'part of a rupee' => ['amount', '99.5'],
    'a last day before the first' => ['period_to', '2026-12-30'],
    'a first day without a last' => ['period_to', ''],
    'due before it was written' => ['due_on', '2026-12-24'],
    'written in the future' => ['issued_on', '2026-12-26'],
    'no key' => ['request_key', ''],
]);

test('only an opened madrasa gets an invoice', function (string $status) {
    $this->madrasa->forceFill(['status' => $status])->save();
    writeInvoice($this->madrasa)->assertSessionHasErrors('action');
    expect(PlanInvoice::query()->exists())->toBeFalse();
})->with([Tenant::STATUS_PENDING, Tenant::STATUS_REJECTED, Tenant::STATUS_DELETED]);

test('payments bring down what is left on an invoice', function () {
    writeInvoice($this->madrasa);
    $invoice = PlanInvoice::query()->sole();

    writePayment($this->madrasa, ['invoice_id' => $invoice->id, 'amount' => 2000])->assertSessionHasNoErrors();
    $this->get(route('platform.invoices.index', ['status' => 'open']))->assertInertia(fn (Assert $page) => $page
        ->where('owed', 3000)->where('rows.data.0.status', 'partial')->where('rows.data.0.paid', 2000)->where('rows.data.0.left', 3000));

    writePayment($this->madrasa, ['invoice_id' => $invoice->id, 'amount' => 3000])->assertSessionHasNoErrors();
    $this->get(route('platform.invoices.index', ['status' => 'open']))->assertInertia(fn (Assert $page) => $page->where('owed', 0)->has('rows.data', 0));
    $this->get(route('platform.invoices.index', ['status' => 'paid']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data.0.status', 'paid')->where('rows.data.0.left', 0));

    // Paying too much never makes another invoice look paid.
    writePayment($this->madrasa, ['invoice_id' => $invoice->id, 'amount' => 700]);
    writeInvoice($this->madrasa, ['amount' => 1000]);
    $this->get(route('platform.invoices.index'))->assertInertia(fn (Assert $page) => $page->where('owed', 1000));
});

test('an unpaid invoice is late from the day after its due date', function () {
    writeInvoice($this->madrasa);

    $this->travelTo('2027-01-01 08:00:00');
    $this->get(route('platform.invoices.index', ['status' => 'late']))->assertInertia(fn (Assert $page) => $page->where('late', 0)->has('rows.data', 0));
    $this->travelTo('2027-01-02 08:00:00');
    $this->get(route('platform.invoices.index', ['status' => 'late']))->assertInertia(fn (Assert $page) => $page
        ->where('late', 5000)->where('rows.data.0.late', true));
});

test('a payment is never put on an invoice of another madrasa or a cancelled one', function () {
    $other = Tenant::create(['name' => 'South Madrasa']);
    writeInvoice($other);
    $foreign = PlanInvoice::query()->sole();
    writeInvoice($this->madrasa);
    $own = PlanInvoice::query()->where('tenant_id', $this->madrasa->id)->sole();
    $this->post(route('platform.invoices.cancel', $own), ['reason' => 'Written by mistake'])->assertSessionHasNoErrors();
    $waiting = sentPayment($this->madrasa, $this->owner);

    foreach ([$foreign->id, $own->id, 999_999] as $id) {
        writePayment($this->madrasa, ['invoice_id' => $id])->assertSessionHasErrors('invoice_id');
        $this->post(route('platform.payments.verify', $waiting), ['invoice_id' => $id])->assertSessionHasErrors('invoice_id');
    }
    expect(PlanPayment::query()->count())->toBe(1)->and($waiting->fresh()->state)->toBe(PlanPayment::WAITING);
});

test('an invoice with money on it is not cancelled until the money is back', function () {
    writeInvoice($this->madrasa);
    $invoice = PlanInvoice::query()->sole();
    $cancel = fn () => $this->post(route('platform.invoices.cancel', $invoice), ['reason' => 'The madrasa left us']);

    $waiting = sentPayment($this->madrasa, $this->owner, ['invoice_id' => $invoice->id]);
    $cancel()->assertSessionHasErrors('reason');
    $this->post(route('platform.payments.verify', $waiting), ['invoice_id' => $invoice->id])->assertSessionHasNoErrors();
    $cancel()->assertSessionHasErrors('reason');
    payBack($waiting, ['amount' => 5000])->assertSessionHasNoErrors();
    $cancel()->assertSessionHasNoErrors();

    expect($invoice->fresh()->cancel_reason)->toBe('The madrasa left us')
        ->and(PlatformAuditLog::query()->where('action', 'invoice_cancelled')->count())->toBe(1);
    $this->get(route('platform.invoices.index', ['status' => 'cancelled']))->assertInertia(fn (Assert $page) => $page
        ->where('owed', 0)->where('rows.data.0.status', 'cancelled')->where('rows.data.0.left', 0));
    expect(fn () => $invoice->delete())->toThrow(LogicException::class);
});

test('a payment the madrasa sent counts only after it is confirmed', function () {
    writeInvoice($this->madrasa);
    $invoice = PlanInvoice::query()->sole();
    $payment = sentPayment($this->madrasa, $this->owner, ['invoice_id' => $invoice->id]);

    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page->where('payments', 1));
    $this->get(route('platform.payments.index', ['state' => 'waiting']))->assertInertia(fn (Assert $page) => $page
        ->where('total', 0)->where('waiting', 1)->has('rows.data', 1)
        ->where('rows.data.0.check.invoices.0.id', $invoice->id)->where('rows.data.0.check.suggested', '2027-01-31')
        ->where('rows.data.0.check.endsOn', '2026-12-31')->where('rows.data.0.refundable', 0));
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('paid', 0)->where('owed', 5000)->where('invoices.data.0.waiting', true));

    $this->post(route('platform.payments.verify', $payment), ['invoice_id' => $invoice->id, 'access_ends_on' => ''])->assertSessionHasNoErrors();

    $payment->refresh();
    expect($payment->state)->toBe(PlanPayment::VERIFIED)
        ->and($payment->checked_by_name)->toBe('Platform Owner')
        // The date never moves by itself.
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31')
        ->and(PlatformAuditLog::query()->where('action', 'payment_verified')->sole()->changes)->toBeNull();
    Notification::assertSentTo($this->owner, PlanMoneyNotification::class, fn ($mail) => $mail->event === 'payment_verified');
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('paid', 5000)->where('owed', 0)->where('payments.data.0.check', null));
});

test('the suggested end date is saved only when it is confirmed with the payment, and adds one period', function () {
    $payment = sentPayment($this->madrasa, $this->owner);
    $this->post(route('platform.payments.verify', $payment), ['access_ends_on' => '2027-01-31'])->assertSessionHasNoErrors();

    expect($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-01-31')
        ->and(Subscription::query()->where('tenant_id', $this->madrasa->id)->orderBy('id')->get()->last()->starts_on->toDateString())->toBe('2027-01-01')
        ->and(PlatformAuditLog::query()->where('action', 'payment_verified')->sole()->changes)->toBe(['access_ends_on' => ['2026-12-31', '2027-01-31']]);

    // The same button pressed twice does nothing more.
    $this->post(route('platform.payments.verify', $payment), ['access_ends_on' => '2027-02-28'])->assertSessionHasErrors('payment');
    expect($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-01-31');
});

test('the suggestion follows the billing and the invoice, and is empty when nothing can be renewed', function () {
    $suggested = fn () => $this->get(route('platform.madrasas.show', $this->madrasa))->inertiaProps('suggestedEnd');

    expect($suggested())->toBe('2027-01-31');
    $this->madrasa->lastSubscription->forceFill(['billing' => 'yearly'])->save();
    expect($suggested())->toBe('2027-12-31');
    // An invoice for a time that is already paid suggests nothing.
    writeInvoice($this->madrasa, ['period_from' => '2026-12-01', 'period_to' => '2026-12-31']);
    writeInvoice($this->madrasa, ['title' => 'Setup', 'period_from' => '', 'period_to' => '']);
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('openInvoices.0.suggested', null)->where('openInvoices.1.suggested', null));
    $this->madrasa->forceFill(['access_ends_on' => null])->save();
    expect($suggested())->toBeNull();
});

test('a refused payment never counts and the owner is told why', function () {
    $payment = sentPayment($this->madrasa, $this->owner);

    $this->post(route('platform.payments.refuse', $payment), ['reason' => 'no'])->assertSessionHasErrors('reason');
    $this->post(route('platform.payments.refuse', $payment), ['reason' => 'Nothing arrived in the account'])->assertSessionHasNoErrors();

    expect($payment->fresh()->state)->toBe(PlanPayment::REFUSED)
        ->and($payment->fresh()->refuse_reason)->toBe('Nothing arrived in the account');
    Notification::assertSentTo($this->owner, PlanMoneyNotification::class, function ($mail) {
        return $mail->event === 'payment_refused' && str_contains((string) $mail->toMail($this->owner)->render(), 'Nothing arrived in the account');
    });
    // Neither a second answer, nor a refund, nor a cancellation of it.
    $this->post(route('platform.payments.verify', $payment))->assertSessionHasErrors('payment');
    payBack($payment)->assertSessionHasErrors('amount');
    $this->post(route('platform.payments.cancel', $payment), ['reason' => 'Never came in'])->assertSessionHasErrors('reason');
    $this->get(route('platform.payments.index'))->assertInertia(fn (Assert $page) => $page->where('total', 0)->where('waiting', 0)->has('rows.data', 1));
});

test('a reference number used before is pointed out while checking', function () {
    writePayment($this->madrasa, ['reference' => 'JC-1']);
    $first = PlanPayment::query()->sole();
    sentPayment(Tenant::create(['name' => 'South Madrasa']), $this->owner, ['state' => PlanPayment::REFUSED]);
    $waiting = sentPayment($this->madrasa, $this->owner, ['paid_on' => '2026-12-25']);

    $this->get(route('platform.payments.index', ['state' => 'waiting']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data.0.id', $waiting->id)->where('rows.data.0.check.sameReference', [$first->number()]));
});

test('refunds come off the total and the invoice, and never add up to more than was paid', function () {
    writeInvoice($this->madrasa);
    $invoice = PlanInvoice::query()->sole();
    writePayment($this->madrasa, ['invoice_id' => $invoice->id]);
    $payment = PlanPayment::query()->sole();

    payBack($payment)->assertSessionHasNoErrors();
    payBack($payment, ['amount' => 3001])->assertSessionHasErrors('amount');
    $this->get(route('platform.payments.index'))->assertInertia(fn (Assert $page) => $page
        ->where('total', 3000)->where('rows.data.0.refundable', 3000)->where('rows.data.0.refunds.0.amount', 2000));
    $this->get(route('platform.invoices.index'))->assertInertia(fn (Assert $page) => $page->where('owed', 2000)->where('rows.data.0.status', 'partial'));

    payBack($payment, ['amount' => 3000])->assertSessionHasNoErrors();
    payBack($payment, ['amount' => 1])->assertSessionHasErrors('amount');
    expect($payment->fresh()->refunded)->toBe(5000)
        ->and(PlanRefund::query()->count())->toBe(2)
        ->and(PlatformAuditLog::query()->where('action', 'payment_refunded')->count())->toBe(2);
    Notification::assertSentTo($this->owner, PlanMoneyNotification::class, fn ($mail) => $mail->event === 'payment_refunded');
    $this->get(route('platform.payments.index'))->assertInertia(fn (Assert $page) => $page->where('total', 0));
});

test('the same refund form sent twice is one refund', function () {
    writePayment($this->madrasa);
    $payment = PlanPayment::query()->sole();
    $key = (string) Str::uuid();
    payBack($payment, ['request_key' => $key])->assertSessionHasNoErrors();
    payBack($payment, ['request_key' => $key])->assertSessionHasNoErrors();

    expect(PlanRefund::query()->count())->toBe(1)->and($payment->fresh()->refunded)->toBe(2000);
});

test('a wrong refund form saves nothing', function (string $field, mixed $value) {
    writePayment($this->madrasa, ['paid_on' => '2026-12-20']);
    payBack(PlanPayment::query()->sole(), [$field => $value])->assertSessionHasErrors($field);

    expect(PlanRefund::query()->exists())->toBeFalse()->and(PlanPayment::query()->sole()->refunded)->toBe(0);
})->with([
    'zero' => ['amount', 0],
    'less than zero' => ['amount', -1],
    'more than paid' => ['amount', 5001],
    'before the payment' => ['refunded_on', '2026-12-19'],
    'in the future' => ['refunded_on', '2026-12-26'],
    'no reason' => ['reason', ''],
    'unknown method' => ['method', 'barter'],
    'no key' => ['request_key', ''],
]);

test('a cancelled refund counts as received again, and only then the payment can be cancelled', function () {
    writePayment($this->madrasa);
    $payment = PlanPayment::query()->sole();
    payBack($payment);
    $refund = PlanRefund::query()->sole();

    $this->post(route('platform.payments.cancel', $payment), ['reason' => 'Wrong madrasa'])->assertSessionHasErrors('reason');
    $this->post(route('platform.refunds.cancel', $refund), ['reason' => 'Money was not sent'])->assertSessionHasNoErrors();
    $this->post(route('platform.refunds.cancel', $refund), ['reason' => 'Once more'])->assertSessionHasNoErrors();

    expect($payment->fresh()->refunded)->toBe(0)
        ->and($refund->fresh()->cancel_reason)->toBe('Money was not sent')
        ->and(PlatformAuditLog::query()->where('action', 'refund_cancelled')->count())->toBe(1);
    $this->post(route('platform.payments.cancel', $payment), ['reason' => 'Wrong madrasa'])->assertSessionHasNoErrors();
    payBack($payment)->assertSessionHasErrors('amount');
    expect(fn () => $refund->delete())->toThrow(LogicException::class);
});

test('money of a deleted madrasa can still be settled, without opening its plan', function () {
    writePayment($this->madrasa);
    $paid = PlanPayment::query()->sole();
    $waiting = sentPayment($this->madrasa, $this->owner);
    $this->madrasa->forceFill(['status' => Tenant::STATUS_DELETED, 'status_before_deletion' => 'active', 'deleted_at' => now()])->save();
    Notification::fake();

    payBack($paid)->assertSessionHasNoErrors();
    $this->post(route('platform.payments.verify', $waiting), ['access_ends_on' => '2027-01-31'])->assertSessionHasErrors('action');
    expect($waiting->fresh()->state)->toBe(PlanPayment::WAITING);
    $this->post(route('platform.payments.verify', $waiting))->assertSessionHasNoErrors();

    expect($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31')
        ->and($this->madrasa->fresh()->status)->toBe(Tenant::STATUS_DELETED);
    Notification::assertNothingSentTo($this->owner);
});

test('an invoice prints with what was paid, and with the accounts only while something is owed', function () {
    PlatformAccount::query()->create(['name' => 'Test Bank', 'account_title' => 'Software Office', 'account_number' => '0001112223']);
    writeInvoice($this->madrasa, ['note' => 'Thank you for paying on time']);
    $invoice = PlanInvoice::query()->sole();
    $print = fn () => $this->get(route('platform.invoices.print', $invoice))->assertOk();

    $print()->assertSee($invoice->number())->assertSee('North Madrasa')->assertSee('Rs 5,000')
        ->assertSee('0001112223')->assertSee('Thank you for paying on time')
        ->assertHeader('Cache-Control', 'no-store, private');
    writePayment($this->madrasa, ['invoice_id' => $invoice->id]);
    $print()->assertDontSee('0001112223')->assertSee('−5,000')->assertSee(PlanPayment::query()->sole()->number());

    foreach (['ur', 'ar'] as $locale) {
        app()->setLocale($locale);
        expect(view('documents.plan-invoice', [
            'invoice' => $invoice, 'payments' => collect(), 'left' => 5000, 'accounts' => PlatformAccount::forPayer(), 'office' => [], 'rtl' => true,
            'money' => fn (int $amount) => (string) $amount, 'day' => fn () => '—',
        ])->render())->toContain('dir="rtl"')->not->toContain('Left to pay');
    }
});

test('the accounts need the password again and every change is logged', function () {
    $account = ['name' => 'Test Bank', 'account_title' => 'Software Office', 'account_number' => '۰۰۰۱۱۱۲۲۲۳', 'iban' => '', 'password' => 'password'];

    $this->post(route('platform.accounts.store'), [...$account, 'password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post(route('platform.accounts.store'), [...$account, 'account_number' => ''])->assertSessionHasErrors('account_number');
    $this->post(route('platform.accounts.store'), [...$account, 'iban' => 'PK00TEST0000000000000000'])->assertSessionHasErrors('iban');
    expect(PlatformAccount::query()->exists())->toBeFalse();

    $this->post(route('platform.accounts.store'), $account)->assertSessionHasNoErrors();
    $saved = PlatformAccount::query()->sole();
    expect($saved->account_number)->toBe('0001112223')->and($saved->updated_by_name)->toBe('Platform Owner');

    $this->patch(route('platform.accounts.update', $saved), [...$account, 'account_number' => '9998887776'])->assertSessionHasNoErrors();
    expect(PlatformAuditLog::query()->where('action', 'account_saved')->latest('id')->first()->changes)
        ->toBe(['account_number' => ['0001112223', '9998887776']]);

    $this->delete(route('platform.accounts.destroy', $saved), ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->delete(route('platform.accounts.destroy', $saved), ['password' => 'password'])->assertSessionHasNoErrors();
    expect(PlatformAccount::query()->exists())->toBeFalse()
        ->and(PlatformAuditLog::query()->where('action', 'account_removed')->sole()->changes['account_number'])->toBe(['9998887776', null]);
});

test('the migration is not undone while that would turn waiting or refunded money into received money', function (Closure $use) {
    $use($this);
    $migration = require database_path('migrations/2028_01_07_000001_add_plan_invoices_and_refunds.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class)
        ->and(Schema::hasTable('plan_invoices'))->toBeTrue();
})->with([
    'an invoice' => [fn ($test) => writeInvoice($test->madrasa)],
    'a payment a madrasa sent' => [fn ($test) => sentPayment($test->madrasa, $test->owner)],
    'an account' => [fn () => PlatformAccount::query()->create(['name' => 'Test Bank', 'account_title' => 'Software Office'])],
]);

test('nobody of a madrasa reaches the platform side of invoices, checks, refunds and accounts', function (?string $role) {
    writeInvoice($this->madrasa);
    writePayment($this->madrasa);
    $invoice = PlanInvoice::query()->sole();
    $paid = PlanPayment::query()->sole();
    $waiting = sentPayment($this->madrasa, $this->owner);
    $refund = $paid->refunds()->create(['tenant_id' => $this->madrasa->id, 'amount' => 1, 'refunded_on' => '2026-12-25', 'method' => 'cash', 'reason' => 'A test', 'request_key' => (string) Str::uuid()]);
    $account = PlatformAccount::query()->create(['name' => 'Test Bank', 'account_title' => 'Software Office', 'account_number' => '0001112223']);
    $this->flushSession();
    if ($role === null) {
        auth()->logout();
    } else {
        $person = User::factory()->create();
        $this->madrasa->users()->attach($person->id, ['role' => $role]);
        $this->actingAs($person);
    }
    $refused = fn (TestResponse $response) => $role === null ? $response->assertRedirect(route('login')) : $response->assertForbidden();

    $refused($this->get(route('platform.invoices.index')));
    $refused($this->get(route('platform.invoices.print', $invoice)));
    $refused(writeInvoice($this->madrasa, ['amount' => 1]));
    $refused($this->post(route('platform.invoices.cancel', $invoice), ['reason' => 'Not allowed']));
    $refused($this->post(route('platform.payments.verify', $waiting), ['access_ends_on' => '2099-01-01']));
    $refused($this->post(route('platform.payments.refuse', $waiting), ['reason' => 'Not allowed']));
    $refused(payBack($paid));
    $refused($this->get(route('platform.payments.proof', $waiting)));
    $refused($this->post(route('platform.refunds.cancel', $refund), ['reason' => 'Not allowed']));
    $refused($this->get(route('platform.accounts.index')));
    $refused($this->post(route('platform.accounts.store'), ['name' => 'My own', 'account_title' => 'Me', 'account_number' => '123456', 'password' => 'password']));
    $refused($this->patch(route('platform.accounts.update', $account), ['name' => 'My own', 'account_title' => 'Me', 'account_number' => '123456', 'password' => 'password']));
    $refused($this->delete(route('platform.accounts.destroy', $account), ['password' => 'password']));

    expect(PlanInvoice::query()->sole()->cancelled_at)->toBeNull()
        ->and($waiting->fresh()->state)->toBe(PlanPayment::WAITING)
        ->and($paid->fresh()->refunded)->toBe(0)
        ->and($refund->fresh()->cancelled_at)->toBeNull()
        ->and(PlatformAccount::query()->sole()->account_number)->toBe('0001112223')
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31');
})->with(['a guest' => [null], Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STAFF, Tenant::ROLE_PARENT]);
