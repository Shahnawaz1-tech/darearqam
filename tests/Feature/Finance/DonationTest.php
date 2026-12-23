<?php

use App\Models\Donation;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Tenant;
use App\Services\Finance\FundBalances;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** @param array<string, mixed> $changes */
function gift(array $changes = []): array
{
    return [
        'fund' => 'atiyat', 'received_on' => '2026-12-18', 'amount' => 5000, 'method' => 'cash',
        'donor_name' => 'Haji Sahib', 'request_key' => (string) Str::uuid(), ...$changes,
    ];
}

function balance(string $fund): int
{
    return app(FundBalances::class)->of(Fund::forKind($fund));
}

test('a gift goes into its own fund with a receipt, once', function (): void {
    $form = gift(['fund' => 'zakat']);
    $this->post(route('admin.donations.store'), $form)->assertSessionHas('receipt');
    $this->post(route('admin.donations.store'), $form)->assertSessionHas('success', 'Donation saved. Receipt D-000001');

    expect(Donation::sole())->number->toBe('D-000001')->recorded_by_name->toBe($this->mine['owner']->name)
        ->and(balance('zakat'))->toBe(5000)->and(balance('general'))->toBe(0)->and(balance('atiyat'))->toBe(0)
        ->and(fn () => Donation::sole()->delete())->toThrow(LogicException::class);
    $this->get(route('admin.donations.receipt', Donation::sole()))->assertOk()->assertSee('D-000001')->assertSee('Haji Sahib')->assertSee('Rs 5,000');
});

test('the giver may stay unnamed, and Urdu receipts read right to left', function (): void {
    $this->post(route('admin.donations.store'), gift(['donor_name' => null]));
    $this->post(route('locale.update'), ['locale' => 'ur']);

    $this->get(route('admin.donations.receipt', Donation::sole()))->assertOk()->assertSee('dir="rtl"', false)->assertSee('عطیات');
});

test('zakat stays untouched until the guidance is added', function (): void {
    $this->post(route('admin.donations.store'), gift(['fund' => 'zakat']));

    $this->post(route('admin.expenses.store'), [
        'spent_on' => '2026-12-19', 'category' => 'Food', 'description' => 'Meals', 'amount' => 100, 'fund' => 'zakat',
        'method' => 'cash', 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasErrors('fund');
    expect(Expense::count())->toBe(0)->and(balance('zakat'))->toBe(5000);
});

test('a gift already spent cannot be cancelled', function (): void {
    $this->post(route('admin.donations.store'), gift());
    $this->post(route('admin.expenses.store'), [
        'spent_on' => '2026-12-19', 'category' => 'Food', 'description' => 'Meals', 'amount' => 4000, 'fund' => 'atiyat',
        'method' => 'cash', 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();
    $gift = Donation::sole();
    $cancel = fn () => $this->post(route('admin.donations.cancel', $gift), ['reason' => 'Cheque returned']);

    $cancel()->assertSessionHasErrors('reason');
    expect($gift->fresh()->cancelled_at)->toBeNull()->and(balance('atiyat'))->toBe(1000);
    $this->post(route('admin.expenses.cancel', Expense::sole()), ['reason' => 'Wrong fund']);
    $cancel()->assertSessionHasNoErrors();
    expect($gift->fresh()->cancel_reason)->toBe('Cheque returned')->and(balance('atiyat'))->toBe(0);
});

test('only the owner or an admin enters what was in hand at the start', function (): void {
    $form = ['fund' => 'atiyat', 'opening_cash' => 1000, 'opening_bank' => 500];
    $this->put(route('admin.donations.opening.update'), $form)->assertSessionHasNoErrors();
    expect(balance('atiyat'))->toBe(1500);
    $this->get(route('admin.donations.index'))->assertInertia(fn (Assert $page) => $page
        ->where('canOpen', true)->where('funds.4.balance', 1500)->where('funds.1.locked', true));

    foreach ([$this->mine['accountant'], $this->mine['main']['admin']] as $user) {
        openAs($user, $this->mine['tenant']);
        $this->put(route('admin.donations.opening.update'), $form)->assertForbidden();
    }
});

test('a branch records its own gifts and sees no fund balances', function (): void {
    $this->post(route('admin.donations.store'), gift(['donor_name' => 'Head office giver']));
    $head = Donation::sole();
    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->post(route('admin.donations.store'), gift(['donor_name' => 'Branch giver', 'branch_id' => null]));

    expect(Donation::where('donor_name', 'Branch giver')->sole()->branch_id)->toBe($this->mine['main']['branch']->id);
    $this->get(route('admin.donations.index'))->assertInertia(fn (Assert $page) => $page->where('funds', null)->has('rows.data', 1)->where('total', 5000));
    expect($this->get(route('admin.donations.export'))->streamedContent())->toContain('Branch giver')->not->toContain('Head office giver');
    $this->get(route('admin.donations.receipt', $head))->assertForbidden();
    $this->post(route('admin.donations.cancel', $head), ['reason' => 'Not theirs'])->assertForbidden();
});

test('gifts are checked and kept inside the madrasa', function (): void {
    $this->post(route('admin.donations.store'), gift());
    $mine = Donation::sole();
    $this->post(route('admin.donations.store'), gift(['fund' => 'other', 'amount' => -1, 'received_on' => '2027-01-01']))
        ->assertSessionHasErrors(['fund', 'amount', 'received_on']);

    $other = moneyMadrasa('Other');
    openAs($other['owner'], $other['tenant']);
    $this->get(route('admin.donations.index'))->assertInertia(fn (Assert $page) => $page->has('rows.data', 0)->where('funds.4.balance', 0));
    $this->get(route('admin.donations.receipt', $mine))->assertNotFound();
    $this->post(route('admin.donations.cancel', $mine), ['reason' => 'Not theirs'])->assertNotFound();
    $this->post(route('admin.donations.store'), gift(['branch_id' => $this->mine['main']['branch']->id]))->assertSessionHasErrors('branch_id');

    foreach ([Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] as $role) {
        openAs(member($this->mine['tenant'], $role), $this->mine['tenant']);
        $this->get(route('admin.donations.index'))->assertForbidden();
        $this->post(route('admin.donations.store'), gift())->assertForbidden();
    }
});
