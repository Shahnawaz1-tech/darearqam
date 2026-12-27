<?php

use App\Enums\OnlineGateway;
use App\Jobs\CheckOnlinePayments;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\PlanCheckout;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanMoneyNotification;
use App\Services\Gateways\GatewayProblem;
use App\Services\MadrasaSubscriptions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(8, 0));
    $this->platform = User::factory()->create(['name' => 'Platform Owner']);
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->plan = Plan::create(['name' => 'Basic', 'monthly_price' => 5000, 'yearly_price' => 50000, 'is_active' => true]);
    [$this->madrasa, $this->owner] = payingMadrasa('North Madrasa', $this->plan, $this->platform);
    $this->invoice = openInvoice($this->madrasa);
});

/** @return array{Tenant, User} */
function payingMadrasa(string $name, Plan $plan, User $platform): array
{
    $madrasa = Tenant::create(['name' => $name]);
    $madrasa->forceFill(['plan_id' => $plan->id, 'access_ends_on' => '2026-12-31'])->save();
    app(MadrasaSubscriptions::class)->begin($madrasa, $platform);
    $owner = User::factory()->create(['name' => "Owner of {$name}"]);
    $madrasa->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    return [$madrasa, $owner];
}

/** @param array<string, mixed> $changes */
function openInvoice(Tenant $madrasa, array $changes = []): PlanInvoice
{
    return PlanInvoice::query()->create([
        'tenant_id' => $madrasa->id, 'title' => 'Basic', 'period_from' => '2027-01-01', 'period_to' => '2027-01-31', 'amount' => 5000,
        'issued_on' => '2026-12-25', 'due_on' => '2027-01-01', 'request_key' => (string) Str::uuid(), ...$changes,
    ]);
}

/** @param array<string, mixed> $changes a gateway that madrasas can pay with */
function gateway(string $name = 'safepay', array $changes = []): PaymentGateway
{
    $keys = [
        'safepay' => ['public_key' => 'sec_public', 'secret_key' => 'top-secret', 'webhook_secret' => 'hook-secret'],
        'jazzcash' => ['merchant_id' => 'MC1', 'password' => 'pw1', 'integrity_salt' => 'salt1'],
        'easypaisa' => ['store_id' => '77', 'account_number' => 'ACC9', 'username' => 'shop', 'password' => 'pw2'],
    ];

    return PaymentGateway::query()->create([
        'name' => $name, 'live' => true, 'enabled' => true, 'credentials' => $keys[$name],
        'keys_saved_at' => now()->subDay(), 'tested_at' => now()->subDay(), ...$changes,
    ]);
}

/**
 * Safepay as its guide describes it. $says changes what it answers about a payment.
 *
 * @param  array<string, mixed>  $says
 */
function safepay(array $says = [], string $tracker = 'track_1'): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(function (Sent $sent) use ($says, $tracker) {
        return match (true) {
            str_ends_with($sent->url(), '/order/payments/v3/') => Http::response(['data' => ['tracker' => ['token' => $tracker, 'state' => 'TRACKER_STARTED']]]),
            str_ends_with($sent->url(), '/client/passport/v1/token') => Http::response(['data' => 'pass-1==']),
            str_contains($sent->url(), '/reporter/api/v1/payments/') => Http::response(['ok' => true, 'data' => array_replace_recursive([
                'token' => $tracker, 'state' => 'TRACKER_ENDED',
                'metadata' => ['order_id' => ['value' => PlanCheckout::query()->where('gateway_reference', $tracker)->value('reference')]],
                'charge' => ['amount' => ['currency' => 'PKR', 'amount' => 500000]],
            ], $says)]),
            default => Http::response([], 404),
        };
    });
}

/** @param array<string, mixed> $data */
function payOnline(PlanInvoice $invoice, array $data = ['gateway' => 'safepay']): TestResponse
{
    return test()->post(route('admin.plan.online.store', $invoice), $data);
}

/** The payer's browser coming back. It has no session here. */
function comeBack(PlanCheckout $checkout, string $method = 'get'): TestResponse
{
    return test()->{$method}(route('gateways.back', [$checkout->gateway->value, $checkout->reference]));
}

/** @param array<string, mixed> $data */
function safepayNews(string $tracker = 'track_1', string $type = 'payment.succeeded', string $secret = 'hook-secret'): TestResponse
{
    $body = json_encode(['token' => 'evt', 'version' => '2.0.0', 'type' => $type, 'data' => ['tracker' => $tracker, 'state' => 'TRACKER_ENDED', 'amount' => 500000]]);

    return test()->call('POST', route('gateways.news', 'safepay'), server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SFPY_SIGNATURE' => hash_hmac('sha512', $body, $secret),
    ], content: $body);
}

test('the keys are stored encrypted, asked for with a password and never sent to a page or the log', function () {
    $url = route('platform.accounts.gateways.update', 'safepay');
    $form = ['live' => false, 'keys' => ['public_key' => 'sec_abc', 'secret_key' => 'very-secret', 'webhook_secret' => ''], 'password' => 'password'];

    $this->put($url, $form)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->put($url, $form)->assertForbidden();
    foreach (['billing', 'support'] as $role) {
        $worker = User::factory()->create();
        $worker->forceFill(['platform_role' => $role, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($worker)->put($url, $form)->assertForbidden();
        $this->patch(route('platform.accounts.gateways.toggle', 'safepay'), ['enabled' => true, 'password' => 'password'])->assertForbidden();
        $this->post(route('platform.accounts.gateways.test', 'safepay'), ['amount' => 10])->assertForbidden();
    }

    $this->actingAs($this->platform);
    $this->put($url, [...$form, 'password' => 'wrong'])->assertSessionHasErrors('password');
    $this->put($url, [...$form, 'keys' => ['public_key' => 'sec_abc']])->assertSessionHasErrors('keys.secret_key');
    $this->put($url, [...$form, 'keys' => [...$form['keys'], 'other' => 'x']])->assertSessionHasErrors('keys');
    expect(PaymentGateway::query()->count())->toBe(0);
    $this->put($url, $form)->assertSessionHasNoErrors();

    $saved = PaymentGateway::named(OnlineGateway::Safepay);
    $page = $this->get(route('platform.accounts.index'))->assertOk();
    expect(DB::table('payment_gateways')->value('credentials'))->not->toContain('very-secret')
        ->and($saved->keys())->toBe(['public_key' => 'sec_abc', 'secret_key' => 'very-secret'])
        ->and($saved->toArray())->not->toHaveKey('credentials')
        ->and($page->getContent())->not->toContain('very-secret')->not->toContain('sec_abc')
        ->and(PlatformAuditLog::query()->get()->toJson())->toContain('gateway_saved')->not->toContain('very-secret')->not->toContain('sec_abc');
    $page->assertInertia(fn (Assert $page) => $page->where('ready', true)->has('gateways', 3)
        ->where('gateways.0.keys.1', ['name' => 'secret_key', 'needed' => true, 'saved' => true])
        ->where('gateways.0.keys.2.saved', false)->where('gateways.0.open', false)->where('gateways.1.guided', false));
});

test('new keys switch a gateway off, an empty field keeps the key, and test keys never become real ones', function () {
    $gateway = gateway();
    $url = route('platform.accounts.gateways.update', 'safepay');
    $this->actingAs($this->platform);

    $this->put($url, ['live' => false, 'keys' => ['public_key' => 'sec_test'], 'password' => 'password'])->assertSessionHasErrors('keys.secret_key');
    expect($gateway->refresh()->isOpen())->toBeTrue();

    $this->put($url, ['live' => true, 'keys' => ['public_key' => 'sec_new', 'secret_key' => ''], 'password' => 'password'])->assertSessionHasNoErrors();
    expect($gateway->refresh()->keys())->toBe(['public_key' => 'sec_new', 'secret_key' => 'top-secret', 'webhook_secret' => 'hook-secret'])
        ->and($gateway->enabled)->toBeFalse()->and($gateway->tested_at)->toBeNull();
});

test('a gateway is switched on only with real keys that a test payment came through with', function () {
    $gateway = gateway(changes: ['live' => false, 'enabled' => false]);
    $switch = fn (bool $on, string $password = 'password') => $this->patch(route('platform.accounts.gateways.toggle', 'safepay'), ['enabled' => $on, 'password' => $password]);
    $this->actingAs($this->platform);

    $switch(true)->assertSessionHasErrors('enabled');
    $gateway->update(['live' => true, 'tested_at' => null]);
    $switch(true)->assertSessionHasErrors('enabled');
    $gateway->update(['tested_at' => now()]);
    $switch(true, 'wrong')->assertSessionHasErrors('password');
    $switch(true)->assertSessionHasNoErrors();
    expect($gateway->refresh()->isOpen())->toBeTrue();
    $switch(false)->assertSessionHasNoErrors();
    expect($gateway->refresh()->isOpen())->toBeFalse()
        ->and(PlatformAuditLog::query()->pluck('action')->all())->toBe(['gateway_on', 'gateway_off']);
});

test('a test payment proves the keys and is never income', function () {
    $gateway = gateway(changes: ['live' => false, 'enabled' => false, 'tested_at' => null, 'keys_saved_at' => now()]);
    safepay(['charge' => ['amount' => ['amount' => 1000]]]);
    $this->actingAs($this->platform);

    $this->post(route('platform.accounts.gateways.test', 'safepay'), ['amount' => 5000])->assertSessionHasErrors('amount');
    $to = $this->post(route('platform.accounts.gateways.test', 'safepay'), ['amount' => 10])->headers->get('Location');
    $checkout = PlanCheckout::query()->sole();
    parse_str((string) parse_url($to, PHP_URL_QUERY), $query);

    expect($to)->toStartWith('https://sandbox.api.getsafepay.com/embedded?')
        ->and($query)->toMatchArray(['environment' => 'sandbox', 'tracker' => 'track_1', 'tbt' => 'pass-1==', 'redirect_url' => route('gateways.back', ['safepay', $checkout->reference])])
        ->and($checkout->tenant_id)->toBeNull()->and($checkout->reference)->toMatch('/^PC[A-Z0-9]{18}$/');
    Http::assertSent(fn (Sent $sent) => str_ends_with($sent->url(), '/order/payments/v3/') && $sent->hasHeader('X-SFPY-MERCHANT-SECRET', 'top-secret')
        && $sent['amount'] === 1000 && $sent['currency'] === 'PKR' && $sent['metadata']['order_id'] === $checkout->reference);

    comeBack($checkout)->assertRedirect(route('platform.accounts.index', ['online' => $checkout->reference]));
    expect($checkout->refresh()->state)->toBe('paid')->and($gateway->refresh()->tested_at)->not->toBeNull()
        ->and($gateway->isOpen())->toBeFalse()->and(PlanPayment::query()->count())->toBe(0);
    $this->get(route('platform.accounts.index', ['online' => $checkout->reference]))
        ->assertInertia(fn (Assert $page) => $page->where('online.0.now', true)->where('online.0.madrasa', null)->where('online.0.state', 'paid'));
});

test('wrong keys: the platform owner is told to look at the keys, a madrasa to pay another way', function () {
    gateway();
    Http::fake(fn () => Http::response(['error' => 'unauthorized'], 401));

    $this->actingAs($this->platform)->post(route('platform.accounts.gateways.test', 'safepay'), ['amount' => 10])
        ->assertSessionHasErrors(['gateway' => 'Safepay did not accept the test payment, and nothing was taken. Check that the keys are complete and of the right kind.']);
    $this->actingAs($this->owner);
    payOnline($this->invoice)->assertSessionHasErrors(['gateway' => 'Safepay did not accept the payment, and nothing was taken. Try again later, or pay into an account.']);
    expect(PlanCheckout::query()->pluck('state')->all())->toBe(['failed', 'failed']);
});

test('a test with old keys proves nothing about new ones', function () {
    $gateway = gateway(changes: ['live' => false, 'enabled' => false, 'tested_at' => null]);
    safepay(['charge' => ['amount' => ['amount' => 1000]]]);
    $this->actingAs($this->platform)->post(route('platform.accounts.gateways.test', 'safepay'), ['amount' => 10]);
    $this->travel(5)->minutes();
    $gateway->update(['keys_saved_at' => now()]);
    comeBack(PlanCheckout::query()->sole());

    expect(PlanCheckout::query()->sole()->state)->toBe('paid')->and($gateway->refresh()->tested_at)->toBeNull();
});

test('a confirmed payment counts once, moves the last day and tells everyone', function () {
    gateway();
    safepay();
    $this->actingAs($this->owner)->get(route('admin.plan.index'))->assertInertia(fn (Assert $page) => $page
        ->where('gateways', [['id' => 'safepay', 'name' => 'Safepay', 'phone' => false]])->where('checkout', null));

    // Whatever amount the browser adds is not read.
    $to = payOnline($this->invoice, ['gateway' => 'safepay', 'amount' => 1])->headers->get('Location');
    expect($to)->toStartWith('https://getsafepay.com/embedded?')->toContain('environment=production');
    $checkout = PlanCheckout::query()->sole();
    expect($checkout->amount)->toBe(5000)->and(PlanPayment::query()->count())->toBe(0);

    comeBack($checkout)->assertStatus(303)->assertRedirect(route('admin.plan.index', ['online' => $checkout->reference]));
    comeBack($checkout);
    safepayNews()->assertNoContent();
    app()->call([new CheckOnlinePayments, 'handle']);

    $payment = PlanPayment::query()->sole();
    expect($payment->only(['tenant_id', 'invoice_id', 'amount', 'state', 'method', 'reference', 'checked_by_name', 'recorded_by']))->toBe([
        'tenant_id' => $this->madrasa->id, 'invoice_id' => $this->invoice->id, 'amount' => 5000, 'state' => 'verified', 'method' => 'card',
        'reference' => 'track_1', 'checked_by_name' => 'Safepay', 'recorded_by' => $this->owner->id,
    ])->and($checkout->refresh()->plan_payment_id)->toBe($payment->id)
        ->and($this->madrasa->refresh()->access_ends_on->toDateString())->toBe('2027-01-31')
        ->and(Subscription::query()->where('tenant_id', $this->madrasa->id)->latest('id')->first()->created_by_name)->toBe($this->owner->name)
        ->and(PlatformAuditLog::query()->where('action', 'payment_online')->sole()->changes)->toBe(['access_ends_on' => ['2026-12-31', '2027-01-31']]);
    Notification::assertSentToTimes($this->platform, PlanMoneyNotification::class, 1);
    Notification::assertSentTo($this->platform, PlanMoneyNotification::class, fn ($notice) => $notice->event === 'payment_online'
        && str_contains(implode(' ', $notice->toMail($this->platform)->introLines), '31 January 2027'));
    Notification::assertSentToTimes($this->owner, PlanMoneyNotification::class, 1);

    $this->get(route('admin.plan.index', ['online' => $checkout->reference]))->assertInertia(fn (Assert $page) => $page
        ->where('checkout.state', 'paid')->where('checkout.invoice', $this->invoice->number())->where('owed', 0));
    payOnline($this->invoice)->assertSessionHasErrors('gateway');
    expect(PlanCheckout::query()->count())->toBe(1);
});

test('coming back is no proof: only what the gateway answers counts', function (string $says, string $state) {
    gateway();
    safepay(['state' => $says]);
    $this->actingAs($this->owner);
    payOnline($this->invoice);
    $checkout = PlanCheckout::query()->sole();
    $this->get(route('gateways.back', ['safepay', $checkout->reference]).'?tracker=track_1&state=TRACKER_ENDED&success=true');

    expect($checkout->refresh()->state)->toBe($state)->and(PlanPayment::query()->count())->toBe(0)
        ->and($this->madrasa->refresh()->access_ends_on->toDateString())->toBe('2026-12-31');
})->with([['TRACKER_STARTED', 'open'], ['TRACKER_ENROLLED', 'open'], ['SOMETHING_NEW', 'open'], ['TRACKER_CANCELLED', 'failed'], ['TRACKER_EXPIRED', 'failed']]);

test('an answer that does not fit counts for nothing and a person is told', function (array $says, string $problem) {
    gateway();
    safepay($says);
    $this->actingAs($this->owner);
    payOnline($this->invoice);
    $checkout = PlanCheckout::query()->sole();
    comeBack($checkout);
    comeBack($checkout);

    expect($checkout->refresh()->only(['state', 'problem', 'plan_payment_id']))->toBe(['state' => 'review', 'problem' => $problem, 'plan_payment_id' => null])
        ->and(PlanPayment::query()->count())->toBe(0)
        ->and($this->madrasa->refresh()->access_ends_on->toDateString())->toBe('2026-12-31')
        ->and(PlatformAuditLog::query()->where('action', 'payment_online_odd')->count())->toBe(1);
    Notification::assertSentToTimes($this->platform, PlanMoneyNotification::class, 1);
    Notification::assertNotSentTo($this->owner, PlanMoneyNotification::class);

    $billing = User::factory()->create();
    $billing->forceFill(['platform_role' => 'billing'])->save();
    $mail = Notification::sent($this->platform, PlanMoneyNotification::class)->sole();
    expect($mail->toMail($this->platform)->actionUrl)->toBe(route('platform.accounts.index'))
        ->and($mail->toMail($billing)->actionUrl)->toBeNull();
})->with([
    'less money' => [['charge' => ['amount' => ['amount' => 100]]], 'amount'],
    'no amount' => [['charge' => ['amount' => ['amount' => null]]], 'amount'],
    'other currency' => [['charge' => ['amount' => ['currency' => 'USD']]], 'currency'],
    'other order' => [['metadata' => ['order_id' => ['value' => 'PCSOMEBODYELSE000000']]], 'reference'],
    'other payment' => [['token' => 'track_2'], 'reference'],
    'paid back' => [['state' => 'TRACKER_REFUNDED'], 'changed'],
    'disputed' => [['state' => 'TRACKER_DISPUTED'], 'changed'],
]);

test('the gateway is believed only with the right signature, and then it is still asked', function () {
    gateway();
    safepay(['state' => 'TRACKER_STARTED']);
    $this->actingAs($this->owner);
    payOnline($this->invoice);
    app('auth')->forgetGuards();
    $asked = fn (): int => Http::recorded(fn (Sent $sent) => str_contains($sent->url(), '/reporter/'))->count();

    safepayNews(secret: 'guess')->assertForbidden();
    $this->postJson(route('gateways.news', 'safepay'), ['type' => 'payment.succeeded', 'data' => ['tracker' => 'track_1']])->assertForbidden();
    safepayNews(type: 'payment.failed')->assertNoContent();
    safepayNews(tracker: 'track_of_another_shop')->assertNoContent();
    expect($asked())->toBe(0);

    // Signed, but the gateway itself does not say that it is paid: it should call again.
    safepayNews()->assertStatus(503);
    expect($asked())->toBe(1)->and(PlanPayment::query()->count())->toBe(0);
    safepay();
    safepayNews()->assertNoContent();
    expect(PlanPayment::query()->sole()->state)->toBe('verified');

    $this->post(route('gateways.news', 'jazzcash'))->assertNotFound();
    $this->post('/api/gateways/unknown/news')->assertNotFound();
    PaymentGateway::named(OnlineGateway::Safepay)->update(['credentials' => ['public_key' => 'a', 'secret_key' => 'b']]);
    safepayNews(secret: '')->assertForbidden();
});

test('money for an invoice that was settled in the meantime waits for a person', function (Closure $meanwhile) {
    gateway();
    safepay();
    $this->actingAs($this->owner);
    payOnline($this->invoice);
    $meanwhile($this->invoice);
    comeBack(PlanCheckout::query()->sole());

    $payment = PlanPayment::query()->where('from_madrasa', true)->sole();
    expect($payment->only(['state', 'invoice_id', 'amount', 'checked_by_name']))->toBe(['state' => 'waiting', 'invoice_id' => null, 'amount' => 5000, 'checked_by_name' => null])
        ->and($this->madrasa->refresh()->access_ends_on->toDateString())->toBe('2026-12-31')
        ->and(PlanCheckout::query()->sole()->state)->toBe('paid');
    Notification::assertSentTo($this->platform, PlanMoneyNotification::class, fn ($notice) => $notice->event === 'payment_online_extra');
    Notification::assertNotSentTo($this->owner, PlanMoneyNotification::class);

    // The usual check of payments takes it from here.
    $this->actingAs($this->platform)->post(route('platform.payments.refuse', $payment), ['reason' => 'Paid back at Safepay'])->assertSessionHasNoErrors();
    expect($payment->refresh()->state)->toBe('refused');
})->with([
    'cancelled' => [fn (PlanInvoice $invoice) => $invoice->forceFill(['cancelled_at' => now()])->save()],
    'paid by hand' => [fn (PlanInvoice $invoice) => PlanPayment::query()->create([
        'tenant_id' => $invoice->tenant_id, 'invoice_id' => $invoice->id, 'amount' => 1000, 'paid_on' => '2026-12-25', 'method' => 'cash', 'request_key' => (string) Str::uuid(),
    ])],
]);

test('only what is left is asked for, and the last day follows the period of the invoice', function (array $invoice, ?string $endsOn) {
    gateway();
    $invoice = openInvoice($this->madrasa, $invoice);
    PlanPayment::query()->create(['tenant_id' => $this->madrasa->id, 'invoice_id' => $invoice->id, 'amount' => 4000, 'paid_on' => '2026-12-25', 'method' => 'cash', 'request_key' => (string) Str::uuid()]);
    safepay(['charge' => ['amount' => ['amount' => 100000]]]);
    $this->actingAs($this->owner);
    payOnline($invoice);
    comeBack(PlanCheckout::query()->sole());

    expect(PlanCheckout::query()->sole()->amount)->toBe(1000)->and($invoice->paid())->toBe(5000)
        ->and($this->madrasa->refresh()->access_ends_on->toDateString())->toBe($endsOn);
})->with([
    'next month' => [[], '2027-01-31'],
    'without a period' => [['period_from' => null, 'period_to' => null], '2026-12-31'],
    'a month long over' => [['period_from' => '2026-10-01', 'period_to' => '2026-10-31'], '2026-12-31'],
]);

test('nobody pays, sees or checks what belongs to another madrasa', function () {
    gateway();
    safepay();
    [$other, $stranger] = payingMadrasa('South Madrasa', $this->plan, $this->platform);
    $this->actingAs($this->owner);
    payOnline($this->invoice);
    $reference = PlanCheckout::query()->sole()->reference;

    $this->actingAs($stranger);
    payOnline($this->invoice)->assertNotFound();
    $this->get(route('admin.plan.online.open', $reference))->assertNotFound();
    $this->post(route('admin.plan.online.check', $reference))->assertNotFound();
    $this->get(route('admin.plan.index', ['online' => $reference]))->assertInertia(fn (Assert $page) => $page->where('checkout', null));

    $teacher = User::factory()->create();
    $this->madrasa->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $this->actingAs($teacher);
    payOnline($this->invoice)->assertForbidden();
    $this->post(route('admin.plan.online.check', $reference))->assertForbidden();
    expect(PlanCheckout::query()->count())->toBe(1)->and(PlanPayment::query()->count())->toBe(0);
});

test('a madrasa whose plan is over can still pay, a suspended one cannot', function () {
    gateway();
    safepay();
    $this->madrasa->forceFill(['access_ends_on' => '2026-11-01'])->save();
    $this->actingAs($this->owner);
    expect($this->madrasa->refresh()->accessState())->toBe(Tenant::ACCESS_READ_ONLY);
    payOnline($this->invoice)->assertSessionHasNoErrors();
    $checkout = PlanCheckout::query()->sole();
    $this->post(route('admin.plan.online.check', $checkout->reference))->assertRedirect();
    expect($checkout->refresh()->state)->toBe('paid')->and($this->madrasa->refresh()->access_ends_on->toDateString())->toBe('2027-01-31');

    $this->madrasa->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();
    payOnline(openInvoice($this->madrasa))->assertSessionHasErrors('madrasa');
    expect(PlanCheckout::query()->count())->toBe(1);
});

test('a gateway that is off, in test or untested is neither offered nor accepted', function (array $changes) {
    gateway(changes: $changes);
    $this->actingAs($this->owner);
    $this->get(route('admin.plan.index'))->assertInertia(fn (Assert $page) => $page->where('gateways', []));
    payOnline($this->invoice)->assertSessionHasErrors('gateway');
    payOnline($this->invoice, ['gateway' => 'paypal'])->assertSessionHasErrors('gateway');
    expect(PlanCheckout::query()->count())->toBe(0);
})->with([[['enabled' => false]], [['live' => false]], [['tested_at' => null]], [['credentials' => []]]]);

test('nothing is paid twice: a payment on its way or already made is found first', function () {
    gateway();
    safepay(['state' => 'TRACKER_STARTED']);
    $this->actingAs($this->owner);
    payOnline($this->invoice);
    // Paid, but the payer closed the window and begins again.
    safepay();
    payOnline($this->invoice)->assertSessionHasErrors('gateway');
    expect(PlanCheckout::query()->count())->toBe(1)->and(PlanPayment::query()->sole()->state)->toBe('verified');

    $next = openInvoice($this->madrasa);
    PlanPayment::query()->create([
        'tenant_id' => $this->madrasa->id, 'invoice_id' => $next->id, 'amount' => 5000, 'paid_on' => '2026-12-25', 'method' => 'bank',
        'request_key' => (string) Str::uuid(), 'state' => PlanPayment::WAITING, 'from_madrasa' => true,
    ]);
    payOnline($next)->assertSessionHasErrors('gateway');
    expect(PlanCheckout::query()->count())->toBe(1);
});

test('when the gateway does not answer nothing is lost and nothing is made up', function () {
    Exceptions::fake();
    gateway();
    Http::fake(['*' => Http::response(['error' => 'top-secret'], 500)]);
    $this->actingAs($this->owner);
    payOnline($this->invoice)->assertSessionHasErrors('gateway');
    expect(PlanCheckout::query()->sole()->state)->toBe('failed');
    Exceptions::assertReported(fn (GatewayProblem $problem) => $problem->getMessage() === 'Safepay start: HTTP 500.');

    safepay();
    payOnline($this->invoice);
    $checkout = PlanCheckout::query()->latest('id')->first();
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('down'));
    comeBack($checkout)->assertStatus(303);
    expect($checkout->refresh()->state)->toBe('open');
});

test('JazzCash gets a signed form and is asked before anything counts', function () {
    gateway('jazzcash');
    $this->actingAs($this->owner);
    $checkoutUrl = payOnline($this->invoice, ['gateway' => 'jazzcash'])->headers->get('Location');
    $checkout = PlanCheckout::query()->sole();
    expect($checkoutUrl)->toBe(route('admin.plan.online.open', $checkout->reference));

    $page = $this->get($checkoutUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    // The browser may send this form to JazzCash, and only this page has that right.
    expect($page->headers->get('Content-Security-Policy'))->toContain("form-action 'self' https: https://payments.jazzcash.com.pk;")
        ->and($this->get('/admin/plan')->headers->get('Content-Security-Policy'))->toContain("form-action 'self';");
    preg_match_all('/name="([^"]+)" value="([^"]*)"/', $page->getContent(), $found);
    $fields = array_map(html_entity_decode(...), array_combine($found[1], $found[2]));
    $hash = $fields['pp_SecureHash'];
    $signed = array_filter(array_diff_key($fields, ['pp_SecureHash' => 1]), fn (string $value): bool => $value !== '');
    ksort($signed);
    expect($page->getContent())->toContain('action="https://payments.jazzcash.com.pk/CustomerPortal/transactionmanagement/merchantform/"')->not->toContain('salt1')
        ->and($fields)->toMatchArray(['pp_Amount' => '500000', 'pp_TxnCurrency' => 'PKR', 'pp_TxnRefNo' => $checkout->reference, 'pp_TxnDateTime' => '20261225130000'])
        ->and($hash)->toBe(strtoupper(hash_hmac('sha256', 'salt1&'.implode('&', $signed), 'salt1')));

    $answer = ['pp_ResponseCode' => '000', 'pp_Status' => 'Pending'];
    Http::fake(function () use (&$answer) {
        return Http::response($answer);
    });
    // It comes back with a form from another website: no token, no session, and no new session either.
    app('auth')->forgetGuards();
    $back = $this->post(route('gateways.back', ['jazzcash', $checkout->reference]), ['pp_ResponseCode' => '000', 'pp_Amount' => '1'])->assertStatus(303);
    expect($back->headers->getCookies())->toBe([])->and($checkout->refresh()->state)->toBe('open');

    $answer = ['pp_ResponseCode' => '199', 'pp_Status' => ''];
    comeBack($checkout, 'post');
    expect($checkout->refresh()->state)->toBe('open');
    $answer = ['pp_ResponseCode' => '000', 'pp_Status' => 'Completed', 'pp_PaymentResponseCode' => '121', 'pp_RetrievalReferenceNo' => 'RRN5'];
    comeBack($checkout, 'post');
    expect($checkout->refresh()->state)->toBe('paid')
        ->and(PlanPayment::query()->sole()->only(['method', 'reference', 'checked_by_name', 'state']))->toBe(['method' => 'mobile', 'reference' => 'RRN5', 'checked_by_name' => 'JazzCash', 'state' => 'verified']);
    Http::assertSent(fn (Sent $sent) => $sent->url() === 'https://payments.jazzcash.com.pk/ApplicationAPI/API/PaymentInquiry/Inquire' && $sent['pp_TxnRefNo'] === $checkout->reference
        && $sent['pp_SecureHash'] === strtoupper(hash_hmac('sha256', "salt1&MC1&pw1&{$checkout->reference}&1.1", 'salt1')));

    // The form is only for an attempt that is still open.
    $this->actingAs($this->owner)->get($checkoutUrl)->assertNotFound();
});

test('Easypaisa asks on the phone and is asked afterwards', function () {
    gateway('easypaisa');
    $this->actingAs($this->owner);
    $status = 'PENDING';
    Http::fake([
        '*/initiate-ma-transaction' => Http::response(['responseCode' => '0000', 'responseDesc' => 'SUCCESS']),
        '*/inquire-transaction' => function (Sent $sent) use (&$status) {
            return Http::response(['orderId' => $sent['orderId'], 'storeId' => '77', 'responseCode' => '0000', 'transactionStatus' => $status, 'transactionAmount' => 5000.0]);
        },
    ]);

    payOnline($this->invoice, ['gateway' => 'easypaisa'])->assertSessionHasErrors('phone');
    payOnline($this->invoice, ['gateway' => 'easypaisa', 'phone' => '042 1234567'])->assertSessionHasErrors('phone');
    expect(PlanCheckout::query()->count())->toBe(0);

    $to = payOnline($this->invoice, ['gateway' => 'easypaisa', 'phone' => '+92 300 1234567']);
    $checkout = PlanCheckout::query()->sole();
    $to->assertRedirect(route('admin.plan.index', ['online' => $checkout->reference]));
    expect($checkout->state)->toBe('open')->and(json_encode(DB::table('plan_checkouts')->get()))->not->toContain('3001234567');
    Http::assertSent(fn (Sent $sent) => str_ends_with($sent->url(), 'initiate-ma-transaction') && $sent->hasHeader('Credentials', base64_encode('shop:pw2'))
        && $sent['mobileAccountNo'] === '03001234567' && $sent['transactionAmount'] === '5000.00' && $sent['orderId'] === $checkout->reference);

    $status = 'PAID';
    $this->post(route('admin.plan.online.check', $checkout->reference));
    expect($checkout->refresh()->state)->toBe('paid')->and(PlanPayment::query()->sole()->checked_by_name)->toBe('Easypaisa');
});

test('a wallet that says no costs nothing, and one that says nothing is asked about later', function () {
    gateway('easypaisa');
    $this->actingAs($this->owner);
    $form = ['gateway' => 'easypaisa', 'phone' => '03001234567'];
    Http::fake(['*' => Http::response(['responseCode' => '0013', 'responseDesc' => 'LOW BALANCE'])]);
    payOnline($this->invoice, $form)->assertSessionHasErrors('gateway');
    $refused = PlanCheckout::query()->sole();
    expect($refused->state)->toBe('failed');
    $this->post(route('admin.plan.online.check', $refused->reference));
    expect($refused->refresh()->state)->toBe('failed');

    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('timed out'));
    payOnline($this->invoice, $form)->assertSessionHasNoErrors();
    expect(PlanCheckout::query()->latest('id')->first()->state)->toBe('open');

    Http::swap(new Factory);
    Http::fake(fn (Sent $sent) => Http::response(['orderId' => $sent['orderId'], 'storeId' => '77', 'transactionStatus' => 'PAID', 'transactionAmount' => '5000.0']));
    app()->call([new CheckOnlinePayments, 'handle']);
    expect(PlanCheckout::query()->latest('id')->first()->state)->toBe('paid')->and(PlanPayment::query()->count())->toBe(1);
});

test('the regular check asks often at first, then hourly, and gives up after some days', function () {
    Exceptions::fake();
    gateway();
    safepay(['state' => 'TRACKER_STARTED']);
    $this->actingAs($this->owner);
    payOnline($this->invoice);
    $run = function (): int {
        safepay(['state' => 'TRACKER_STARTED']);
        app()->call([new CheckOnlinePayments, 'handle']);

        return Http::recorded()->count();
    };

    expect($run())->toBe(1)->and($run())->toBe(1);
    $this->travel(61)->minutes();
    expect($run())->toBe(1)->and($run())->toBe(0);
    $this->travel(3)->days();
    expect($run())->toBe(1)->and(PlanCheckout::query()->sole()->state)->toBe('expired')->and($run())->toBe(0);

    // Even then a person can ask once more, and a late payment still counts.
    safepay();
    $this->actingAs($this->platform)->post(route('platform.accounts.gateways.check', PlanCheckout::query()->sole()->reference))->assertSessionHas('success');
    expect(PlanPayment::query()->sole()->state)->toBe('verified');
});

test('a silent gateway is not asked again and again in one round, and attempts without keys end', function () {
    Exceptions::fake();
    $gateway = gateway();
    $this->actingAs($this->owner);
    foreach (['track_1', 'track_2', 'track_3'] as $tracker) {
        safepay(tracker: $tracker);
        payOnline(openInvoice($this->madrasa));
    }
    Http::swap(new Factory);
    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;
        throw new ConnectionException('down');
    });
    app()->call([new CheckOnlinePayments, 'handle']);
    expect($calls)->toBe(1);

    $gateway->update(['live' => false]);
    $this->travel(5)->days();
    app()->call([new CheckOnlinePayments, 'handle']);
    expect($calls)->toBe(1)->and(PlanCheckout::query()->pluck('state')->unique()->all())->toBe(['expired']);
});

test('until the tables are there everything else works as before', function () {
    Schema::drop('plan_checkouts');
    Schema::drop('payment_gateways');

    $this->actingAs($this->owner)->get(route('admin.plan.index', ['online' => 'PCAAAAAAAAAAAAAAAAAA']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('gateways', [])->where('checkout', null));
    payOnline($this->invoice)->assertSessionHasErrors('gateway');
    $this->get('/api/gateways/safepay/back/PCAAAAAAAAAAAAAAAAAA')->assertNotFound();
    safepayNews()->assertNotFound();
    app()->call([new CheckOnlinePayments, 'handle']);

    $this->actingAs($this->platform)->get(route('platform.accounts.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('ready', false)->where('online', [])->has('gateways', 3));
    $this->put(route('platform.accounts.gateways.update', 'safepay'), ['live' => false, 'keys' => ['public_key' => 'a', 'secret_key' => 'b'], 'password' => 'password'])
        ->assertSessionHasErrors('gateway');
});

test('the migration is not undone while anything is saved', function () {
    $migration = require database_path('migrations/2028_01_11_000001_add_online_payments.php');
    $gateway = gateway();
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    $gateway->delete();
    $migration->down();
    expect(Schema::hasTable('payment_gateways'))->toBeFalse();
    $migration->up();
    expect(Schema::hasTable('plan_checkouts'))->toBeTrue();
});
