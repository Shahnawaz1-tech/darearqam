<?php

use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(8, 0));
    $this->platform = User::factory()->create(['name' => 'Platform Owner']);
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->forceFill(['access_ends_on' => '2026-12-31'])->save();
    $this->actingAs($this->platform);
});

/** @param array<string, mixed> $changes */
function payPlan(Tenant $madrasa, array $changes = []): TestResponse
{
    return test()->post(route('platform.madrasas.payments.store', $madrasa), [
        'amount' => 5000, 'paid_on' => '2026-12-24', 'method' => 'bank', 'reference' => 'TRX-77',
        'note' => 'January', 'access_ends_on' => '', 'request_key' => (string) Str::uuid(), ...$changes,
    ]);
}

test('a payment is written down and the end date stays where the owner left it', function () {
    payPlan($this->madrasa)->assertSessionHasNoErrors()->assertSessionHas('success');

    $payment = PlanPayment::query()->sole();
    expect($payment->tenant_id)->toBe($this->madrasa->id)
        ->and($payment->amount)->toBe(5000)
        ->and($payment->paid_on->toDateString())->toBe('2026-12-24')
        ->and($payment->recorded_by_name)->toBe('Platform Owner')
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31');

    $log = PlatformAuditLog::query()->where('action', 'payment_recorded')->sole();
    expect($log->tenant_id)->toBe($this->madrasa->id)
        ->and($log->actor_id)->toBe($this->platform->id)
        ->and($log->note)->toBe("{$payment->number()} · Rs 5,000")
        ->and($log->changes)->toBeNull();

    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('paid', 5000)->has('payments.data', 1)
        ->where('payments.data.0.number', $payment->number())
        ->where('payments.data.0.reference', 'TRX-77')->where('payments.data.0.method', 'bank'));
    $this->get(route('platform.payments.index'))->assertInertia(fn (Assert $page) => $page
        ->component('platform/payments')->where('total', 5000)->where('rows.data.0.madrasa.name', 'North Madrasa'));
});

test('a new end date given with the payment is saved and logged with it', function () {
    $this->travelTo('2027-02-01 08:00:00');
    expect($this->madrasa->accessState())->toBe('read_only');

    payPlan($this->madrasa, ['paid_on' => '2027-02-01', 'access_ends_on' => '2027-03-01'])->assertSessionHasNoErrors();

    expect($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-03-01')
        ->and($this->madrasa->fresh()->accessState())->toBe('active')
        ->and(PlatformAuditLog::query()->where('action', 'payment_recorded')->sole()->changes)
        ->toBe(['access_ends_on' => ['2026-12-31', '2027-03-01']]);
});

test('a payment opens nothing else: trial, plan and suspension stay as they were', function () {
    $plan = Plan::create(['name' => 'Basic', 'monthly_price' => 5000, 'is_active' => true]);
    $trial = Tenant::create(['name' => 'Trial Madrasa']);
    $trial->forceFill(['is_trial' => true, 'access_ends_on' => '2027-01-10'])->save();
    $this->madrasa->forceFill(['status' => 'suspended', 'plan_id' => $plan->id])->save();

    payPlan($trial)->assertSessionHasNoErrors();
    payPlan($this->madrasa)->assertSessionHasNoErrors();

    expect($trial->fresh()->is_trial)->toBeTrue()
        ->and($trial->fresh()->plan_id)->toBeNull()
        ->and($this->madrasa->fresh()->status)->toBe('suspended')
        ->and($this->madrasa->fresh()->plan_id)->toBe($plan->id);
});

test('the same form sent twice is one payment', function () {
    $key = (string) Str::uuid();
    payPlan($this->madrasa, ['request_key' => $key, 'access_ends_on' => '2027-01-31'])->assertSessionHasNoErrors();
    // The owner corrects the date in between; the repeat must not move it back.
    $this->madrasa->fresh()->forceFill(['access_ends_on' => '2027-02-15'])->save();
    payPlan($this->madrasa, ['request_key' => $key, 'access_ends_on' => '2027-01-31'])->assertSessionHasNoErrors();

    expect(PlanPayment::query()->count())->toBe(1)
        ->and(PlatformAuditLog::query()->where('action', 'payment_recorded')->count())->toBe(1)
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-02-15');
});

test('a wrong payment form saves nothing', function (string $field, mixed $value) {
    payPlan($this->madrasa, [$field => $value])->assertSessionHasErrors($field);

    expect(PlanPayment::query()->exists())->toBeFalse()
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31');
})->with([
    'no amount' => ['amount', ''],
    'zero' => ['amount', 0],
    'less than zero' => ['amount', -500],
    'part of a rupee' => ['amount', '10.5'],
    'too large' => ['amount', 100_000_001],
    'a day that has not come' => ['paid_on', '2026-12-26'],
    'no day' => ['paid_on', ''],
    'unknown method' => ['method', 'barter'],
    'long reference' => ['reference', str_repeat('x', 101)],
    'no key' => ['request_key', ''],
    'an end date that is no date' => ['access_ends_on', 'next month'],
]);

test('today in Pakistan is accepted while it is still yesterday in UTC', function () {
    $this->travelTo('2026-12-25 20:30:00');

    payPlan($this->madrasa, ['paid_on' => '2026-12-26'])->assertSessionHasNoErrors();
    payPlan($this->madrasa, ['paid_on' => '2026-12-27'])->assertSessionHasErrors('paid_on');
});

test('an application that is not approved cannot have a payment', function () {
    $this->madrasa->forceFill(['status' => 'pending'])->save();

    payPlan($this->madrasa)->assertSessionHasErrors('action');
    expect(PlanPayment::query()->exists())->toBeFalse();
});

test('a cancelled payment stays in the list and no longer counts', function () {
    payPlan($this->madrasa, ['access_ends_on' => '2027-01-31']);
    payPlan($this->madrasa, ['amount' => 700, 'request_key' => (string) Str::uuid()]);
    $payment = PlanPayment::query()->where('amount', 5000)->sole();

    $this->post(route('platform.payments.cancel', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('platform.payments.cancel', $payment), ['reason' => 'Entered for the wrong madrasa'])->assertSessionHasNoErrors();
    $this->post(route('platform.payments.cancel', $payment), ['reason' => 'A second reason'])->assertSessionHasNoErrors();

    $payment->refresh();
    expect($payment->cancelled_at)->not->toBeNull()
        ->and($payment->cancelled_by_name)->toBe('Platform Owner')
        ->and($payment->cancel_reason)->toBe('Entered for the wrong madrasa')
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-01-31')
        ->and(PlatformAuditLog::query()->where('action', 'payment_cancelled')->sole()->note)
        ->toBe("{$payment->number()} · Rs 5,000 · Entered for the wrong madrasa");
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page->where('paid', 700)->has('payments.data', 2));
    $this->get(route('platform.payments.index'))->assertInertia(fn (Assert $page) => $page->where('total', 700)->has('rows.data', 2));
    expect(fn () => $payment->delete())->toThrow(LogicException::class);
});

test('the list is found by month, madrasa, reference and number', function () {
    $other = Tenant::create(['name' => 'South Madrasa']);
    payPlan($this->madrasa, ['paid_on' => '2026-11-30', 'amount' => 100, 'reference' => 'TRX-100']);
    payPlan($this->madrasa, ['paid_on' => '2026-12-01', 'amount' => 200, 'reference' => 'TRX-200']);
    payPlan($other, ['paid_on' => '2026-12-25', 'amount' => 400, 'reference' => null]);
    $last = PlanPayment::query()->where('amount', 400)->sole();

    foreach ([
        [['month' => '2026-12'], 600, 2],
        [['month' => '2026-11'], 100, 1],
        [['search' => 'South'], 400, 1],
        [['search' => 'trx-100'], 100, 1],
        [['search' => $last->number()], 400, 1],
        [['search' => 'north', 'month' => '2026-12'], 200, 1],
        [['search' => 'nobody'], 0, 0],
        [['month' => 'nonsense'], 700, 3],
    ] as [$filters, $total, $count]) {
        $this->get(route('platform.payments.index', $filters))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('total', $total)->has('rows.data', $count));
    }
    // One madrasa's page never shows another's payments.
    $this->get(route('platform.madrasas.show', $other))->assertInertia(fn (Assert $page) => $page->where('paid', 400)->has('payments.data', 1));
});

test('nobody of a madrasa can see, record or cancel plan payments', function (string $role) {
    payPlan($this->madrasa);
    $payment = PlanPayment::query()->sole();
    $person = User::factory()->create();
    $this->madrasa->users()->attach($person->id, ['role' => $role]);
    $this->flushSession();
    $this->actingAs($person);

    $this->get(route('platform.payments.index'))->assertForbidden();
    payPlan($this->madrasa, ['access_ends_on' => '2099-01-01'])->assertForbidden();
    $this->post(route('platform.payments.cancel', $payment), ['reason' => 'Not allowed'])->assertForbidden();

    expect(PlanPayment::query()->count())->toBe(1)
        ->and($payment->fresh()->cancelled_at)->toBeNull()
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31');
})->with([Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STAFF, Tenant::ROLE_PARENT, Tenant::ROLE_STUDENT]);

test('a guest is sent to sign in', function () {
    auth()->logout();

    $this->get(route('platform.payments.index'))->assertRedirect(route('login'));
    payPlan($this->madrasa)->assertRedirect(route('login'));
    expect(PlanPayment::query()->exists())->toBeFalse();
});
