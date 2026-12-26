<?php

use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MadrasaStatusNotification;
use App\Services\MadrasaLifecycle;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-26 08:00:00');
    $this->platform = User::factory()->create(['name' => 'Platform Owner']);
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->owner = User::factory()->create();
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
    $this->basic = Plan::create(['name' => 'Basic', 'monthly_price' => 2000, 'yearly_price' => 20000, 'is_active' => true]);
    $this->large = Plan::create(['name' => 'Large', 'monthly_price' => 5000, 'is_active' => true]);
    $this->actingAs($this->platform);
});

/** @param array<string, mixed> $data */
function choosePlan(Tenant $madrasa, array $data): TestResponse
{
    return test()->put(route('platform.madrasas.subscription', $madrasa), $data);
}

/** @param array<string, mixed> $data */
function renewPlan(Tenant $madrasa, string $endsOn, array $data = []): TestResponse
{
    return test()->post(route('platform.madrasas.subscription.renew', $madrasa), [
        'ends_on' => $endsOn, 'billing' => 'monthly', 'request_key' => (string) Str::uuid(), ...$data,
    ]);
}

function cancelPlan(Tenant $madrasa, string $endsOn, string $reason = 'They asked us to stop'): TestResponse
{
    return test()->post(route('platform.madrasas.subscription.cancel', $madrasa), ['ends_on' => $endsOn, 'reason' => $reason]);
}

/** @return list<array{string|null, string, string|null, string}> plan, first day, last day, status */
function periodsOf(Tenant $madrasa): array
{
    return Subscription::query()->where('tenant_id', $madrasa->id)->orderBy('id')->get()
        ->map(fn (Subscription $period): array => [$period->plan_name, $period->starts_on->toDateString(), $period->ends_on?->toDateString(), $period->status($madrasa->today())])
        ->all();
}

test('the history begins with the trial when a madrasa is approved', function () {
    $applied = Tenant::create(['name' => 'Applied']);
    $applied->forceFill(['status' => 'pending', 'applied_by_id' => User::factory()->create()->id])->save();
    expect($applied->subscriptions()->exists())->toBeFalse();

    app(MadrasaLifecycle::class)->approve($applied, $this->platform);

    $period = $applied->subscriptions()->sole();
    expect($period->is_trial)->toBeTrue()->and($period->plan_id)->toBeNull()->and($period->price)->toBeNull()
        ->and($period->starts_on->toDateString())->toBe('2026-12-26')
        ->and($period->ends_on->toDateString())->toBe($applied->fresh()->access_ends_on->toDateString())
        ->and($period->created_by_name)->toBe('Platform Owner');
});

test('a registered madrasa begins with the plan and price it was given', function (?string $billing, string $kept, string $price) {
    $this->post(route('platform.madrasas.store'), [
        'name' => 'Jamia Arqam', 'country' => 'PK', 'city' => 'Karak', 'admin_name' => 'Umer Khan', 'admin_email' => 'umer@example.com',
        'admin_login' => 'link', 'plan' => (string) $this->basic->id, 'billing' => $billing, 'access_ends_on' => '2027-12-25', 'open' => true,
    ])->assertSessionHasNoErrors();

    $period = Tenant::query()->where('name', 'Jamia Arqam')->sole()->subscriptions()->sole();
    expect([$period->plan_name, $period->billing, $period->price, $period->starts_on->toDateString(), $period->ends_on->toDateString()])
        ->toBe(['Basic', $kept, $price, '2026-12-26', '2027-12-25']);
})->with([['yearly', 'yearly', '20000.00'], [null, 'monthly', '2000.00']]);

test('another plan begins today and closes the period before it', function () {
    $this->madrasa->forceFill(['is_trial' => true, 'access_ends_on' => '2027-01-10', 'approved_at' => '2026-12-11 08:00:00'])->save();

    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'billing' => 'monthly', 'access_ends_on' => '2027-01-25'])->assertSessionHasNoErrors();
    // The trial from before this history was kept is written down first.
    expect(periodsOf($this->madrasa))->toBe([
        [null, '2026-12-11', '2026-12-25', 'changed'], ['Basic', '2026-12-26', '2027-01-25', 'current'],
    ])->and($this->madrasa->fresh()->is_trial)->toBeFalse();

    // Changed again on the same day: the first choice was never used.
    choosePlan($this->madrasa, ['plan_id' => $this->large->id, 'access_ends_on' => '2027-01-25'])->assertSessionHasNoErrors();
    expect(array_column(periodsOf($this->madrasa), 3))->toBe(['changed', 'unused', 'current'])
        ->and($this->madrasa->fresh()->plan_id)->toBe($this->large->id);
});

test('paying per year instead of per month is a new period with the price per year', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'billing' => 'monthly', 'access_ends_on' => '2027-01-10']);
    $this->travelTo('2027-01-05 08:00:00');
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'billing' => 'yearly', 'access_ends_on' => '2028-01-04'])->assertSessionHasNoErrors();

    $last = $this->madrasa->lastSubscription()->sole();
    expect([$last->billing, $last->price, $last->starts_on->toDateString()])->toBe(['yearly', '20000.00', '2027-01-05'])
        ->and(PlatformAuditLog::query()->latest('id')->first()->changes)
        ->toMatchArray(['billing' => ['monthly', 'yearly'], 'price' => ['2000.00', '20000.00'], 'access_ends_on' => ['2027-01-10', '2028-01-04']]);
});

test('a new last day, price or limit of the same plan corrects the period there is', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'price' => '1500', 'access_ends_on' => '2027-02-10', 'staff_limit_override' => 9, 'branch_limit_override' => 2])->assertSessionHasNoErrors();

    $period = $this->madrasa->subscriptions()->where('plan_name', 'Basic')->sole();
    $madrasa = $this->madrasa->fresh();
    expect([$period->price, $period->ends_on->toDateString()])->toBe(['1500.00', '2027-02-10'])
        ->and([$madrasa->access_ends_on->toDateString(), $madrasa->planLimit('staff'), $madrasa->planLimit('branch')])->toBe(['2027-02-10', 9, 2])
        ->and(PlatformAuditLog::query()->latest('id')->first()->changes)->toBe([
            'price' => ['2000.00', '1500.00'], 'access_ends_on' => ['2027-01-25', '2027-02-10'],
            'staff_limit_override' => [null, 9], 'branch_limit_override' => [null, 2],
        ]);

    // Sent again without a change: nothing is written.
    $logs = PlatformAuditLog::query()->count();
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'price' => '1500.00', 'access_ends_on' => '2027-02-10', 'staff_limit_override' => 9, 'branch_limit_override' => 2])->assertSessionHasNoErrors();
    expect(PlatformAuditLog::query()->count())->toBe($logs);
});

test('a renewal adds a period after the last one, whenever it is made', function (string $day, string $begins) {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    $this->travelTo("{$day} 08:00:00");
    renewPlan($this->madrasa, '2027-03-25', ['note' => 'Receipt 40'])->assertSessionHasNoErrors()->assertSessionHas('success');

    $last = $this->madrasa->lastSubscription()->sole();
    expect([$last->plan_name, $last->price, $last->starts_on->toDateString(), $last->ends_on->toDateString()])->toBe(['Basic', '2000.00', $begins, '2027-03-25'])
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-03-25')
        ->and($this->madrasa->fresh()->accessState())->toBe('active')
        ->and($this->madrasa->subscriptions()->where('ends_on', '<', '2027-02-01')->where('plan_name', 'Basic')->sole()->state)->toBe('running');
    $log = PlatformAuditLog::query()->where('action', 'subscription_renewed')->sole();
    expect($log->note)->toBe('Receipt 40')->and($log->changes)->toBe(['access_ends_on' => ['2027-01-25', '2027-03-25']]);
})->with([
    'before its last day' => ['2027-01-10', '2027-01-26'],
    'in the grace days' => ['2027-01-28', '2027-01-26'],
    'long after it ended' => ['2027-02-20', '2027-02-20'],
]);

test('the page shows the running period and the one already added after it', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    renewPlan($this->madrasa, '2028-01-25', ['billing' => 'yearly', 'price' => '18000'])->assertSessionHasNoErrors();

    $this->get(route('platform.madrasas.show', $this->madrasa))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('today', '2026-12-26')
        ->where('subscription.now', ['billing' => 'monthly', 'price' => '2000.00', 'starts_on' => '2026-12-26'])->where('subscription.renewed_from', '2027-01-26')
        ->where('subscription.renews_from', '2028-01-26')
        ->where('subscription.billing', 'yearly')->where('subscription.price', '18000.00')
        ->where('subscription.can_cancel', true)->where('subscription.can_resume', false)->where('subscription.cancelled', null)
        ->where('subscription.periods.0.status', 'upcoming')->where('subscription.periods.1.status', 'current')
        ->where('subscription.periods.0.by', 'Platform Owner'));
});

test('the same renewal sent twice is one renewal', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    $key = (string) Str::uuid();
    renewPlan($this->madrasa, '2027-02-25', ['request_key' => $key])->assertSessionHasNoErrors();
    renewPlan($this->madrasa, '2027-02-25', ['request_key' => $key])->assertSessionHasNoErrors();

    expect($this->madrasa->subscriptions()->where('request_key', $key)->count())->toBe(1)
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-02-25')
        ->and(PlatformAuditLog::query()->where('action', 'subscription_renewed')->count())->toBe(1);
});

test('a renewal that makes no sense is refused and changes nothing', function () {
    // A trial, a madrasa without a plan, and a plan that never ends.
    $this->madrasa->forceFill(['is_trial' => true, 'access_ends_on' => '2027-01-10'])->save();
    renewPlan($this->madrasa, '2027-02-10')->assertSessionHasErrors('action');
    $this->madrasa->forceFill(['is_trial' => false])->save();
    renewPlan($this->madrasa, '2027-02-10')->assertSessionHasErrors('action');
    $this->madrasa->forceFill(['plan_id' => $this->basic->id, 'access_ends_on' => null])->save();
    renewPlan($this->madrasa, '2027-02-10')->assertSessionHasErrors('action');

    $this->madrasa->forceFill(['access_ends_on' => '2027-01-25'])->save();
    renewPlan($this->madrasa, '2027-01-25')->assertSessionHasErrors('ends_on');
    renewPlan($this->madrasa, '2027-02-25', ['billing' => 'weekly'])->assertSessionHasErrors('billing');
    renewPlan($this->madrasa, '2027-02-25', ['price' => '-5'])->assertSessionHasErrors('price');
    renewPlan($this->madrasa, '2027-02-25', ['request_key' => 'again'])->assertSessionHasErrors('request_key');
    expect($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-01-25')
        ->and(PlatformAuditLog::query()->exists())->toBeFalse();
});

test('a plan that is no longer offered can still be renewed by who has it', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    $this->basic->update(['is_active' => false, 'monthly_price' => 2500]);

    renewPlan($this->madrasa, '2027-02-25')->assertSessionHasNoErrors();
    // Without a price of its own it pays what the plan costs now.
    expect($this->madrasa->lastSubscription()->sole()->price)->toBe('2500.00');
});

test('a cancelled plan works until its last day and is not renewed', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    cancelPlan($this->madrasa, '2027-01-25')->assertSessionHasNoErrors()->assertSessionHas('success');

    $madrasa = $this->madrasa->fresh();
    expect($madrasa->accessState())->toBe('active')->and($madrasa->status)->toBe('active')
        ->and(PlatformAuditLog::query()->where('action', 'subscription_cancelled')->sole()->note)->toBe('They asked us to stop');
    Notification::assertSentTo($this->owner, MadrasaStatusNotification::class, fn (MadrasaStatusNotification $mail): bool => str_contains((string) $mail->toMail($this->owner)->render(), 'They asked us to stop'));

    $this->get(route('platform.madrasas.show', $madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('madrasa.plan_cancelled', true)->where('subscription.cancelled.reason', 'They asked us to stop')->where('subscription.cancelled.by', 'Platform Owner')
        ->where('subscription.can_cancel', false)->where('subscription.can_resume', true));
    $this->get(route('platform.madrasas.index'))->assertInertia(fn (Assert $page) => $page->where('madrasas.data.0.plan_cancelled', true));
    cancelPlan($this->madrasa, '2027-01-20')->assertSessionHasErrors('action');

    // Its people hear that it is cancelled, not that it needs a renewal.
    $this->travelTo('2027-01-20 08:00:00');
    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page->where('ending.0.cancelled', true));
    $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('tenancy.current.access.cancelled', true));
    $this->travelTo('2027-01-27 08:00:00');
    expect($madrasa->accessState())->toBe('grace');
});

test('cancelling checks its day and its reason', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);

    cancelPlan($this->madrasa, '2027-01-26')->assertSessionHasErrors('ends_on');
    cancelPlan($this->madrasa, '2026-12-25')->assertSessionHasErrors('ends_on');
    cancelPlan($this->madrasa, 'soon')->assertSessionHasErrors('ends_on');
    cancelPlan($this->madrasa, '2027-01-25', 'no')->assertSessionHasErrors('reason');
    // A trial or a madrasa without a plan has nothing to cancel, and neither has one that ended.
    cancelPlan(Tenant::create(['name' => 'Free']), '2027-01-25')->assertSessionHasErrors('action');
    $this->travelTo('2027-02-20 08:00:00');
    cancelPlan($this->madrasa, '2027-02-20')->assertSessionHasErrors('action');

    expect($this->madrasa->lastSubscription()->sole()->state)->toBe('running')
        ->and($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-01-25');
    Notification::assertNothingSent();
});

test('a plan without a last day gets one when it is cancelled', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id]);
    cancelPlan($this->madrasa, '2027-03-31')->assertSessionHasNoErrors();
    expect($this->madrasa->fresh()->access_ends_on->toDateString())->toBe('2027-03-31');

    // Taken off again, nothing is left that could end.
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id])->assertSessionHasNoErrors();
    expect($this->madrasa->lastSubscription()->sole()->state)->toBe('running');
});

test('a cancelled renewal that has not begun never begins', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    renewPlan($this->madrasa, '2027-02-25');
    cancelPlan($this->madrasa, '2027-01-20')->assertSessionHasNoErrors();

    expect(array_slice(periodsOf($this->madrasa), -2))->toBe([
        ['Basic', '2026-12-26', '2027-01-20', 'cancelled'], ['Basic', '2027-01-26', '2027-02-25', 'unused'],
    ]);
});

test('a cancellation is taken back while the plan runs, by hand or by a renewal', function () {
    $resume = fn (): TestResponse => $this->post(route('platform.madrasas.subscription.resume', $this->madrasa));
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    $resume()->assertSessionHasErrors('action');

    cancelPlan($this->madrasa, '2027-01-25');
    $resume()->assertSessionHasNoErrors();
    $period = $this->madrasa->lastSubscription()->sole();
    expect([$period->state, $period->cancelled_at, $period->cancel_reason, $period->ends_on->toDateString()])->toBe(['running', null, null, '2027-01-25'])
        ->and(PlatformAuditLog::query()->where('action', 'subscription_resumed')->count())->toBe(1);

    cancelPlan($this->madrasa, '2027-01-25');
    renewPlan($this->madrasa, '2027-02-25')->assertSessionHasNoErrors();
    expect($this->madrasa->subscriptions()->where('state', 'cancelled')->exists())->toBeFalse();

    cancelPlan($this->madrasa, '2027-02-25');
    $this->travelTo('2027-02-27 08:00:00');
    $resume()->assertSessionHasErrors('action');
    // What ended cancelled stays so in the history, also after a later renewal.
    renewPlan($this->madrasa, '2027-03-25')->assertSessionHasNoErrors();
    expect(array_slice(array_column(periodsOf($this->madrasa), 3), -2))->toBe(['cancelled', 'current']);
});

test('a payment with a later end date renews a plan, and only moves the end of a trial', function () {
    $pay = fn (Tenant $madrasa, string $endsOn): TestResponse => $this->post(route('platform.madrasas.payments.store', $madrasa), [
        'amount' => 2000, 'paid_on' => '2026-12-26', 'method' => 'bank', 'access_ends_on' => $endsOn, 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'price' => '1800', 'access_ends_on' => '2027-01-25']);
    $pay($this->madrasa, '2027-02-25');
    $last = $this->madrasa->lastSubscription()->sole();
    expect([$last->starts_on->toDateString(), $last->ends_on->toDateString(), $last->price])->toBe(['2027-01-26', '2027-02-25', '1800.00']);

    // An earlier day takes the renewal back.
    $pay($this->madrasa, '2027-01-15');
    expect(array_slice(periodsOf($this->madrasa), -2))->toBe([['Basic', '2026-12-26', '2027-01-15', 'current'], ['Basic', '2027-01-26', '2027-02-25', 'unused']]);

    $trial = Tenant::create(['name' => 'Trial Madrasa']);
    $trial->forceFill(['is_trial' => true, 'access_ends_on' => '2027-01-10'])->save();
    $pay($trial, '2027-02-10');
    expect($trial->subscriptions()->sole()->ends_on->toDateString())->toBe('2027-02-10')
        ->and($trial->fresh()->access_ends_on->toDateString())->toBe('2027-02-10')->and($trial->fresh()->is_trial)->toBeTrue();
});

test('the last period always ends on the day the madrasa is held to', function () {
    $steps = [
        fn () => choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']),
        fn () => renewPlan($this->madrasa, '2027-04-25'),
        fn () => choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-10']),
        fn () => cancelPlan($this->madrasa, '2027-01-05'),
        fn () => renewPlan($this->madrasa, '2028-01-05', ['billing' => 'yearly']),
        fn () => choosePlan($this->madrasa, ['plan_id' => $this->large->id, 'billing' => 'monthly', 'access_ends_on' => '2027-01-25']),
        fn () => choosePlan($this->madrasa, ['access_ends_on' => null]),
    ];
    foreach ($steps as $number => $step) {
        $step()->assertSessionHasNoErrors();
        $madrasa = $this->madrasa->fresh();
        $last = $madrasa->lastSubscription()->sole();
        expect([$last->plan_id, $last->ends_on?->toDateString()])->toBe([$madrasa->plan_id, $madrasa->access_ends_on?->toDateString()], "step {$number}");
    }
});

test('a plan is only given to a madrasa that was opened', function () {
    foreach (['pending', 'rejected', 'deleted'] as $status) {
        $closed = Tenant::create(['name' => ucfirst($status)]);
        $closed->forceFill(['status' => $status, 'plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25'])->save();

        choosePlan($closed, ['plan_id' => $this->large->id])->assertSessionHasErrors();
        renewPlan($closed, '2027-02-25')->assertSessionHasErrors();
        cancelPlan($closed, '2027-01-20')->assertSessionHasErrors();
        expect($closed->subscriptions()->exists())->toBeFalse()->and($closed->fresh()->plan_id)->toBe($this->basic->id);
    }
});

test('only the platform owner changes, renews or cancels a plan', function () {
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    $before = periodsOf($this->madrasa);
    $requests = [
        ['put', route('platform.madrasas.subscription', $this->madrasa), ['plan_id' => $this->large->id]],
        ['post', route('platform.madrasas.subscription.renew', $this->madrasa), ['ends_on' => '2030-01-01', 'billing' => 'monthly', 'request_key' => (string) Str::uuid()]],
        ['post', route('platform.madrasas.subscription.cancel', $this->madrasa), ['ends_on' => '2027-01-01', 'reason' => 'Because I can']],
        ['post', route('platform.madrasas.subscription.resume', $this->madrasa), []],
    ];

    foreach ($requests as [$method, $url, $data]) {
        $this->app['auth']->forgetGuards();
        $this->{$method}($url, $data)->assertRedirect(route('login'));
        $this->actingAs($this->owner)->{$method}($url, $data)->assertForbidden();
    }
    expect(periodsOf($this->madrasa))->toBe($before)->and($this->madrasa->fresh()->plan_id)->toBe($this->basic->id);
});

test('a plan keeps its yearly price and its limits', function () {
    $this->post(route('platform.plans.store'), ['name' => 'Full', 'student_limit' => 500, 'staff_limit' => 40, 'branch_limit' => 3, 'monthly_price' => '4000', 'yearly_price' => '40000.50', 'is_active' => true])->assertSessionHasNoErrors();
    $this->post(route('platform.plans.store'), ['name' => 'Bad', 'staff_limit' => 0, 'branch_limit' => 'many', 'yearly_price' => '-1', 'is_active' => true])->assertSessionHasErrors(['staff_limit', 'branch_limit', 'yearly_price']);

    $this->get(route('platform.plans.index'))->assertInertia(fn (Assert $page) => $page->where('plans', fn ($plans): bool => collect($plans)->contains(
        fn (array $plan): bool => $plan['name'] === 'Full' && $plan['staff_limit'] === 40 && $plan['branch_limit'] === 3 && $plan['yearly_price'] === '40000.50',
    )));
    // The history keeps the name of a plan that is deleted.
    $plan = Plan::query()->where('name', 'Full')->sole();
    choosePlan($this->madrasa, ['plan_id' => $plan->id, 'access_ends_on' => '2027-01-25']);
    choosePlan($this->madrasa, ['plan_id' => $this->basic->id, 'access_ends_on' => '2027-01-25']);
    $this->delete(route('platform.plans.destroy', $plan))->assertSessionHasNoErrors();
    expect(array_column(periodsOf($this->madrasa), 0))->toBe([null, 'Full', 'Basic']);
});
