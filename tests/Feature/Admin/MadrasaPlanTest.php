<?php

use App\Models\Plan;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanMoneyNotification;
use App\Services\MadrasaSubscriptions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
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
    $plan = Plan::create(['name' => 'Basic', 'monthly_price' => 5000, 'student_limit' => 100, 'is_active' => true]);
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->forceFill(['plan_id' => $plan->id, 'access_ends_on' => '2026-12-31'])->save();
    app(MadrasaSubscriptions::class)->begin($this->madrasa, $this->platform);
    $this->other = Tenant::create(['name' => 'South Madrasa']);
    $this->owner = User::factory()->create(['name' => 'Abdullah']);
    $this->madrasa->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
    $this->actingAs($this->owner);
});

/** @param array<string, mixed> $changes */
function invoiceFor(Tenant $madrasa, array $changes = []): PlanInvoice
{
    return PlanInvoice::query()->create([
        'tenant_id' => $madrasa->id, 'title' => 'Basic', 'period_from' => '2027-01-01', 'period_to' => '2027-01-31', 'amount' => 5000,
        'issued_on' => '2026-12-20', 'due_on' => '2026-12-31', 'request_key' => (string) Str::uuid(), 'created_by_name' => 'Platform Owner', ...$changes,
    ]);
}

/** @param array<string, mixed> $changes */
function iHavePaid(array $changes = []): TestResponse
{
    return test()->post(route('admin.plan.pay'), [
        'amount' => 5000, 'paid_on' => '2026-12-25', 'method' => 'mobile', 'reference' => 'JC-55', 'note' => 'From JazzCash',
        'invoice_id' => '', 'request_key' => (string) Str::uuid(), ...$changes,
    ]);
}

test('the owner sees the own plan, invoices, payments and where to pay, and nothing of another madrasa', function () {
    PlatformAccount::query()->create(['name' => 'Test Bank', 'account_title' => 'Software Office', 'account_number' => '0001112223', 'updated_by_name' => 'Platform Owner']);
    invoiceFor($this->madrasa);
    invoiceFor($this->other, ['title' => 'Secret of the other']);
    PlanPayment::query()->create(['tenant_id' => $this->madrasa->id, 'amount' => 100, 'paid_on' => '2026-12-01', 'method' => 'cash', 'note' => 'Always pays late', 'request_key' => (string) Str::uuid(), 'recorded_by_name' => 'Platform Owner', 'checked_by_name' => 'Platform Owner']);
    PlanPayment::query()->create(['tenant_id' => $this->other->id, 'amount' => 777, 'paid_on' => '2026-12-01', 'method' => 'cash', 'request_key' => (string) Str::uuid()]);

    $response = $this->get(route('admin.plan.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/plan')
        ->where('plan.plan', 'Basic')->where('plan.price', '5000.00')->where('plan.ends_on', '2026-12-31')
        ->where('usage.0.limit', 100)->where('owed', 5000)
        ->has('invoices.data', 1)->where('invoices.data.0.title', 'Basic')
        ->has('payments.data', 1)->where('payments.data.0.amount', 100)
        ->has('openInvoices', 1)->where('accounts.0.account_number', '0001112223'));

    // Names and notes of the platform's own people stay with them.
    expect(json_encode($response->inertiaProps(), JSON_THROW_ON_ERROR))
        ->not->toContain('Platform Owner')->not->toContain('Always pays late')->not->toContain('Secret of the other');
});

test('a sent payment waits, tells the platform and changes nothing yet', function () {
    $invoice = invoiceFor($this->madrasa);
    iHavePaid(['invoice_id' => $invoice->id, 'proof' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasNoErrors()->assertSessionHas('success');

    $payment = PlanPayment::query()->sole();
    expect($payment->tenant_id)->toBe($this->madrasa->id)
        ->and($payment->state)->toBe(PlanPayment::WAITING)
        ->and($payment->from_madrasa)->toBeTrue()
        ->and($payment->recorded_by_name)->toBe('Abdullah')
        ->and($payment->invoice_id)->toBe($invoice->id)
        ->and($payment->proof_name)->toBe('receipt.jpg')
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31');
    Storage::disk('private')->assertExists($payment->proof_path);
    expect($payment->proof_path)->toStartWith("tenants/{$this->madrasa->id}/plan-payments/");
    Notification::assertSentTo($this->platform, PlanMoneyNotification::class, fn ($mail) => $mail->event === 'payment_sent');
    $this->get(route('admin.plan.index'))->assertInertia(fn (Assert $page) => $page
        ->where('owed', 5000)->where('invoices.data.0.waiting', true)->where('payments.data.0.state', 'waiting'));
});

test('nothing in the form can confirm the payment or choose another madrasa', function () {
    iHavePaid([
        'state' => 'verified', 'tenant_id' => $this->other->id, 'refunded' => 1, 'access_ends_on' => '2099-01-01',
        'from_madrasa' => false, 'checked_by_name' => 'Me',
    ])->assertSessionHasNoErrors();

    $payment = PlanPayment::query()->sole();
    expect($payment->state)->toBe(PlanPayment::WAITING)
        ->and($payment->tenant_id)->toBe($this->madrasa->id)
        ->and($payment->from_madrasa)->toBeTrue()
        ->and($payment->checked_by_name)->toBeNull()
        ->and($payment->refunded)->toBe(0)
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2026-12-31');
});

test('the same form sent twice is one payment with one file', function () {
    $key = (string) Str::uuid();
    iHavePaid(['request_key' => $key, 'proof' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasNoErrors();
    iHavePaid(['request_key' => $key, 'proof' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasNoErrors();

    expect(PlanPayment::query()->count())->toBe(1)
        ->and(Storage::disk('private')->allFiles())->toHaveCount(1);
    Notification::assertSentToTimes($this->platform, PlanMoneyNotification::class, 1);
});

test('one transaction number is not sent twice, but may be sent again after it was refused', function () {
    iHavePaid()->assertSessionHasNoErrors();
    iHavePaid(['proof' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasErrors('reference');
    expect(PlanPayment::query()->count())->toBe(1)->and(Storage::disk('private')->allFiles())->toBe([]);

    PlanPayment::query()->sole()->forceFill(['state' => PlanPayment::REFUSED])->save();
    iHavePaid()->assertSessionHasNoErrors();
    expect(PlanPayment::query()->count())->toBe(2);
});

test('a wrong form saves nothing and keeps no file', function (string $field, array $changes) {
    iHavePaid(['proof' => UploadedFile::fake()->image('receipt.jpg'), ...array_map(value(...), $changes)])->assertSessionHasErrors($field);
    expect(PlanPayment::query()->exists())->toBeFalse()->and(Storage::disk('private')->allFiles())->toBe([]);
})->with([
    'zero' => ['amount', ['amount' => 0]],
    'a day that has not come' => ['paid_on', ['paid_on' => '2026-12-26']],
    'neither number nor receipt' => ['reference', ['reference' => '', 'proof' => null]],
    'a file that is no receipt' => ['proof', ['proof' => fn () => UploadedFile::fake()->create('receipt.html', 5, 'text/html')]],
    'a file that is too large' => ['proof', ['proof' => fn () => UploadedFile::fake()->create('receipt.pdf', 6000, 'application/pdf')]],
    'an unknown invoice' => ['invoice_id', ['invoice_id' => 999]],
]);

test('cash handed over in person needs no transaction number', function () {
    iHavePaid(['method' => 'cash', 'reference' => ''])->assertSessionHasNoErrors();
    expect(PlanPayment::query()->sole()->reference)->toBeNull();
});

test('ids of another madrasa open nothing', function () {
    $invoice = invoiceFor($this->other);
    Storage::disk('private')->put("tenants/{$this->other->id}/plan-payments/a.jpg", 'secret');
    $payment = PlanPayment::query()->create([
        'tenant_id' => $this->other->id, 'amount' => 777, 'paid_on' => '2026-12-01', 'method' => 'cash', 'request_key' => (string) Str::uuid(),
        'proof_path' => "tenants/{$this->other->id}/plan-payments/a.jpg", 'proof_name' => 'a.jpg',
    ]);

    $this->get(route('admin.plan.invoice', $invoice->id))->assertNotFound();
    $this->get(route('admin.plan.proof', $payment->id))->assertNotFound();
    iHavePaid(['invoice_id' => $invoice->id])->assertSessionHasErrors('invoice_id');
    expect(PlanPayment::query()->count())->toBe(1);
});

test('the own invoice prints and the own receipt downloads, for the owner and the platform', function () {
    $invoice = invoiceFor($this->madrasa);
    iHavePaid(['proof' => UploadedFile::fake()->image('receipt.jpg')]);
    $payment = PlanPayment::query()->sole();

    $this->get(route('admin.plan.invoice', $invoice->id))->assertOk()->assertSee($invoice->number());
    $this->get(route('admin.plan.proof', $payment->id))->assertOk()->assertDownload('receipt.jpg')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->flushSession();
    $this->actingAs($this->platform)->get(route('platform.payments.proof', $payment))->assertOk()->assertDownload('receipt.jpg');

    // A path that points anywhere else is not followed.
    Storage::disk('private')->put('tenants/9/students/photo.jpg', 'secret');
    $payment->forceFill(['proof_path' => 'tenants/9/students/photo.jpg'])->save();
    $this->get(route('platform.payments.proof', $payment))->assertNotFound();
});

test('a madrasa whose plan has ended can still say that it has paid, and nothing else', function () {
    $this->travelTo('2027-03-01 08:00:00');
    expect($this->madrasa->fresh()->accessState())->toBe(Tenant::ACCESS_READ_ONLY);

    $this->get(route('admin.plan.index'))->assertOk();
    iHavePaid(['paid_on' => '2027-03-01'])->assertSessionHasNoErrors();
    expect(PlanPayment::query()->count())->toBe(1);
    $this->post(route('admin.branches.store'), ['name' => 'New branch'])->assertSessionHasErrors('madrasa');
});

test('a suspended madrasa stays closed here too', function () {
    $this->madrasa->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();

    $this->get(route('admin.plan.index'))->assertRedirect(route('madrasa.closed'));
    iHavePaid()->assertSessionHasErrors('madrasa');
    expect(PlanPayment::query()->exists())->toBeFalse();
});

test('only an owner or an admin sees and sends plan payments', function (string $role, bool $allowed) {
    $invoice = invoiceFor($this->madrasa);
    $person = User::factory()->create();
    $this->madrasa->users()->attach($person->id, ['role' => $role]);
    $this->flushSession();
    $this->actingAs($person);

    if ($allowed) {
        $this->get(route('admin.plan.index'))->assertOk();
        iHavePaid()->assertSessionHasNoErrors();

        return;
    }
    $this->get(route('admin.plan.index'))->assertForbidden();
    $this->get(route('admin.plan.invoice', $invoice->id))->assertForbidden();
    iHavePaid()->assertForbidden();
    expect(PlanPayment::query()->exists())->toBeFalse();
})->with([
    [Tenant::ROLE_ADMIN, true],
    [Tenant::ROLE_BRANCH_ADMIN, false],
    [Tenant::ROLE_ACCOUNTANT, false],
    [Tenant::ROLE_STAFF, false],
    [Tenant::ROLE_COMPUTER_OPERATOR, false],
    [Tenant::ROLE_PARENT, false],
    [Tenant::ROLE_STUDENT, false],
]);

test('a guest is sent to sign in', function () {
    auth()->logout();
    $this->get(route('admin.plan.index'))->assertRedirect(route('login'));
    iHavePaid()->assertRedirect(route('login'));
});
