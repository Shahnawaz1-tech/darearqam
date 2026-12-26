<?php

use App\Models\Plan;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlanRefund;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PlatformFigures;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(8, 0));
    $this->boss = User::factory()->create(['name' => 'Platform Owner']);
    $this->boss->forceFill(['is_platform_admin' => true])->save();
    $this->basic = Plan::create(['name' => 'Basic', 'monthly_price' => 5000, 'is_active' => true]);
    $this->large = Plan::create(['name' => 'Large', 'monthly_price' => 9000, 'is_active' => true]);
    $this->actingAs($this->boss);
});

/** @param array<string, mixed> $period */
function runningPlan(string $name, ?Plan $plan, array $period = [], string $status = Tenant::STATUS_ACTIVE): Tenant
{
    $madrasa = Tenant::create(['name' => $name]);
    $madrasa->forceFill(['status' => $status, 'plan_id' => $plan?->id])->save();
    Subscription::query()->create([
        'tenant_id' => $madrasa->id, 'plan_id' => $plan?->id, 'plan_name' => $plan?->name, 'is_trial' => $plan === null, 'billing' => 'monthly',
        'price' => $plan?->monthly_price, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'state' => Subscription::RUNNING, ...$period,
    ]);

    return $madrasa;
}

/** @param array<string, mixed> $changes */
function moneyIn(Tenant $madrasa, int $amount, string $day, array $changes = []): PlanPayment
{
    $payment = PlanPayment::query()->create([
        'tenant_id' => $madrasa->id, 'amount' => $amount, 'paid_on' => $day, 'method' => 'bank', 'reference' => '=1+1',
        'request_key' => (string) Str::uuid(), 'recorded_by_name' => 'Platform Owner', 'state' => PlanPayment::VERIFIED,
    ]);
    $payment->forceFill($changes)->save();

    return $payment;
}

function moneyBack(PlanPayment $payment, int $amount, string $day, bool $cancelled = false): void
{
    PlanRefund::query()->create([
        'tenant_id' => $payment->tenant_id, 'plan_payment_id' => $payment->id, 'amount' => $amount, 'refunded_on' => $day, 'method' => 'cash',
        'reason' => 'Paid twice', 'request_key' => (string) Str::uuid(), 'recorded_by_name' => 'Platform Owner',
    ])->forceFill($cancelled ? ['cancelled_at' => now()] : [])->save();
    $payment->forceFill(['refunded' => $payment->refunded + ($cancelled ? 0 : $amount)])->save();
}

test('monthly income counts plans that run today, a year as one twelfth and a trial as nothing', function () {
    runningPlan('Monthly', $this->basic);
    runningPlan('Yearly', $this->basic, ['billing' => 'yearly', 'price' => 50000, 'ends_on' => '2027-11-30']);
    runningPlan('No last day', $this->large, ['ends_on' => null]);
    runningPlan('Agreed on less', $this->large, ['price' => 1000.50]);
    runningPlan('No price', $this->large, ['price' => null]);
    // None of these bring in money today.
    runningPlan('Trial', null);
    runningPlan('Ended', $this->basic, ['ends_on' => '2026-12-24']);
    runningPlan('Not begun', $this->basic, ['starts_on' => '2026-12-26']);
    runningPlan('Changed', $this->basic, ['state' => Subscription::CHANGED]);
    runningPlan('Suspended', $this->basic, status: Tenant::STATUS_SUSPENDED);
    // Paid for ahead: only the period of today counts.
    $renewed = runningPlan('Renewed', $this->basic);
    Subscription::query()->create(['tenant_id' => $renewed->id, 'plan_id' => $this->basic->id, 'plan_name' => 'Basic', 'billing' => 'monthly', 'price' => 6000, 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31', 'state' => Subscription::RUNNING]);

    // 5000 + 50000 / 12 + 9000 + 1000.50 + 5000
    expect(app(PlatformFigures::class)->recurring())->toBe([
        'monthly' => 24167, 'unpriced' => 1, 'plans' => [
            ['plan' => 'Basic', 'madrasas' => 3, 'monthly' => 14167],
            ['plan' => 'Large', 'madrasas' => 3, 'monthly' => 10001],
        ],
    ]);
});

test('money counts on its own day, and only when it was confirmed', function () {
    $north = runningPlan('North', $this->basic);
    $south = runningPlan('South', $this->basic);
    $first = moneyIn($north, 5000, '2026-11-10');
    moneyBack($first, 2000, '2026-12-02');
    moneyBack($first, 500, '2026-12-03', cancelled: true);
    moneyIn($south, 9000, '2026-12-01', ['method' => 'mobile']);
    moneyIn($south, 7777, '2026-12-05', ['state' => PlanPayment::WAITING]);
    moneyIn($south, 7777, '2026-12-05', ['state' => PlanPayment::REFUSED]);
    moneyIn($south, 7777, '2026-12-05', ['cancelled_at' => now()]);
    $invoice = ['title' => 'Basic', 'amount' => 6000, 'issued_on' => '2026-12-01', 'due_on' => '2026-12-10'];
    PlanInvoice::query()->create([...$invoice, 'tenant_id' => $north->id, 'request_key' => (string) Str::uuid()]);
    PlanInvoice::query()->create([...$invoice, 'tenant_id' => $north->id, 'request_key' => (string) Str::uuid()])->forceFill(['cancelled_at' => now()])->save();

    $this->get(route('platform.reports.index', ['from' => '2026-10', 'to' => '2026-12']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('platform/reports')
        ->where('totals', ['invoiced' => 6000, 'received' => 14000, 'refunded' => 2000, 'owed' => 6000])
        ->where('months', [
            ['month' => '2026-10', 'invoiced' => 0, 'received' => 0, 'refunded' => 0],
            ['month' => '2026-11', 'invoiced' => 0, 'received' => 5000, 'refunded' => 0],
            ['month' => '2026-12', 'invoiced' => 6000, 'received' => 9000, 'refunded' => 2000],
        ])
        ->where('methods', [
            ['method' => 'mobile', 'received' => 9000, 'refunded' => 0],
            ['method' => 'bank', 'received' => 5000, 'refunded' => 0],
            ['method' => 'cash', 'received' => 0, 'refunded' => 2000],
        ])
        ->where('madrasas.data', [
            ['id' => $south->id, 'name' => 'South', 'received' => 9000, 'refunded' => 0, 'owed' => 0],
            ['id' => $north->id, 'name' => 'North', 'received' => 5000, 'refunded' => 2000, 'owed' => 6000],
        ]));

    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page
        ->where('money', ['monthly' => 10000, 'unpriced' => 0, 'received' => 7000, 'owed' => 6000, 'late' => 6000]));
});

test('a new platform shows zeros and no invented figure', function () {
    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page
        ->where('money', ['monthly' => 0, 'unpriced' => 0, 'received' => 0, 'owed' => 0, 'late' => 0])->has('recent', 0));
    $this->get(route('platform.reports.index'))->assertInertia(fn (Assert $page) => $page
        ->has('months', 12)->where('filters', ['from' => '2026-01', 'to' => '2026-12'])->where('methods', [])->has('madrasas.data', 0));
});

test('the months of a report are kept within reason', function (array $query, array $months) {
    $this->get(route('platform.reports.index', $query))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters', ['from' => $months[0], 'to' => $months[1]])->has('months', $months[2]));
})->with([
    'the wrong way round' => [['from' => '2026-12', 'to' => '2026-11'], ['2026-11', '2026-12', 2]],
    'far too long' => [['from' => '2001-01', 'to' => '2026-12'], ['2024-01', '2026-12', 36]],
    'nonsense' => [['from' => 'x', 'to' => ['a']], ['2026-01', '2026-12', 12]],
    'over a new year' => [['from' => '2025-12', 'to' => '2026-01'], ['2025-12', '2026-01', 2]],
]);

test('the file holds each payment and refund, safe to open in a spreadsheet', function () {
    $north = runningPlan('North', $this->basic);
    $payment = moneyIn($north, 5000, '2026-12-01');
    moneyBack($payment, 2000, '2026-12-02');
    moneyIn($north, 7777, '2026-12-05', ['state' => PlanPayment::WAITING]);
    moneyIn($north, 8888, '2026-11-30');

    $response = $this->get(route('platform.reports.export', ['from' => '2026-12', 'to' => '2026-12']))->assertOk();
    $lines = array_map(fn (string $line) => str_getcsv($line, escape: '\\'), explode("\n", trim($response->streamedContent())));

    expect($lines)->toHaveCount(3)
        ->and($lines[1][0])->toBe('2026-12-01')->and($lines[1][3])->toBe('North')->and($lines[1][6])->toBe("'=1+1")->and($lines[1][7])->toBe('5000')
        ->and($lines[2][0])->toBe('2026-12-02')->and($lines[2][7])->toBe('')->and($lines[2][8])->toBe('2000');
});

test('the activity page shows what no other page showed, and finds it again', function () {
    $madrasa = Tenant::create(['name' => 'North Madrasa']);
    $helper = User::factory()->create(['name' => 'Helper']);
    PlatformAuditLog::record($this->boss, 'plan_changed', 'Basic', ['monthly_price' => ['5000.00', '6000.00']]);
    PlatformAuditLog::record($helper, 'suspended', '100%_sure', [], $madrasa);
    PlatformAuditLog::record(null, 'owner_added', 'Account 1');
    $names = fn (array $query) => $this->get(route('platform.activity', $query))->assertOk()->viewData('page')['props']['rows']['data'];
    $actions = fn (array $query) => array_column($names($query), 'action');

    expect($actions([]))->toBe(['owner_added', 'suspended', 'plan_changed'])
        ->and($names([])[1]['madrasa'])->toBe(['id' => $madrasa->id, 'name' => 'North Madrasa'])
        ->and($names([])[1]['by'])->toBe('Helper')
        ->and((array) $names([])[2]['changes'])->toBe(['monthly_price' => ['5000.00', '6000.00']])
        ->and($actions(['group' => 'plans']))->toBe(['plan_changed'])
        ->and($actions(['group' => 'made-up']))->toHaveCount(3)
        ->and($actions(['search' => 'north']))->toBe(['suspended'])
        ->and($actions(['search' => 'helper']))->toBe(['suspended'])
        ->and($actions(['search' => 'basic']))->toBe(['plan_changed'])
        // Taken as written, not as "anything".
        ->and($actions(['search' => '%']))->not->toHaveCount(3)
        ->and($actions(['search' => ['a']]))->toHaveCount(3);
});

test('a day of the activity is a day in Pakistan', function () {
    // 20:00 in UTC on the 24th is one o'clock at night on the 25th in Pakistan.
    PlatformAuditLog::record($this->boss, 'plan_created', 'Early');
    PlatformAuditLog::query()->update(['created_at' => '2026-12-24 20:00:00']);
    $count = fn (array $query) => $this->get(route('platform.activity', $query))->assertOk()->viewData('page')['props']['rows']['total'];

    expect($count(['from' => '2026-12-25', 'to' => '2026-12-25']))->toBe(1)
        ->and($count(['to' => '2026-12-24']))->toBe(0)
        ->and($count(['from' => '2026-02-31', 'to' => 'x']))->toBe(1);
});

test('every logged step has a group and its words in each language', function () {
    $known = collect(PlatformAuditLog::GROUPS)->flatten();
    expect($known->duplicates())->toBeEmpty();
    foreach (['en', 'ur', 'ar'] as $locale) {
        $words = json_decode(file_get_contents(resource_path("js/i18n/locales/{$locale}.json")), true);
        $logged = collect($words)->keys()->filter(fn (string $key) => Str::startsWith($key, 'platform.log.'))->map(fn (string $key) => Str::after($key, 'platform.log.'));
        expect($logged->sort()->values()->all())->toBe($known->sort()->values()->all());
        foreach (array_keys(PlatformAuditLog::GROUPS) as $group) {
            expect($words)->toHaveKey("platform.activity.group.{$group}");
        }
    }
});
