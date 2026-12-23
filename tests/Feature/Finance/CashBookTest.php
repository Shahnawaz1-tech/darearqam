<?php

use App\Models\CashTransfer;
use App\Models\Donation;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\SalarySlip;
use App\Models\StudentFeePayment;
use App\Models\Tenant;
use App\Services\Finance\CashBook;
use App\Services\Finance\FundBalances;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** One month with every kind of movement, and one from the month before. */
function aMonthOfMoney(): void
{
    $mine = test()->mine;
    $key = fn (): string => (string) Str::uuid();
    test()->put(route('admin.donations.opening.update'), ['fund' => 'general', 'opening_cash' => 10000, 'opening_bank' => 20000]);

    test()->post(route('admin.donations.store'), ['fund' => 'atiyat', 'received_on' => '2026-11-15', 'amount' => 700, 'method' => 'cash', 'request_key' => $key()]);
    $bill = billFor($mine['main']['student'], $mine['owner'], 3000);
    test()->post(route('admin.fees.payments.store', $bill), paymentForm(3000, ['paid_at' => '2026-12-02', 'method' => 'cash']));
    test()->post(route('admin.fees.payments.reverse', StudentFeePayment::sole()), ['amount' => 500, 'reason' => 'Given back', 'request_key' => $key()]);
    test()->post(route('admin.donations.store'), ['fund' => 'zakat', 'received_on' => '2026-12-03', 'amount' => 4000, 'method' => 'bank', 'request_key' => $key()]);
    test()->post(route('admin.expenses.store'), ['spent_on' => '2026-12-05', 'category' => 'Food', 'description' => 'Rice', 'amount' => 1200, 'fund' => 'general', 'method' => 'cash', 'request_key' => $key()]);
    test()->post(route('admin.salaries.people.store'), ['name' => 'Qari', 'monthly_amount' => 8000]);
    test()->post(route('admin.salaries.slips.store'), ['month' => '2026-12']);
    test()->post(route('admin.salaries.pay'), ['month' => '2026-12', 'paid_on' => '2026-12-10', 'method' => 'bank', 'fund' => 'general']);
    test()->post(route('admin.cash-book.transfers.store'), ['fund' => 'general', 'source' => 'cash', 'amount' => 2000, 'moved_on' => '2026-12-12', 'request_key' => $key()]);
}

test('the month adds up by cash, bank and fund', function (): void {
    aMonthOfMoney();

    $this->get(route('admin.cash-book.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
        ->component('admin/cash-book')
        ->where('opening', ['cash' => 10700, 'bank' => 20000])
        // Cash: 10700 + 3000 - 500 - 1200 - 2000. Bank: 20000 + 4000 - 8000 + 2000.
        ->where('closing', ['cash' => 10000, 'bank' => 18000])
        ->where('received', 6500)->where('paid', 9200)
        ->where('funds.0', ['kind' => 'general', 'opening' => 30000, 'received' => 2500, 'paid' => 9200, 'closing' => 23300])
        ->where('funds.1', ['kind' => 'zakat', 'opening' => 0, 'received' => 4000, 'paid' => 0, 'closing' => 4000])
        ->has('entries.data', 7)->has('transfers', 1));

    // The cash book and the fund balances agree.
    $closing = app(CashBook::class)->opening('2026-12-21');
    foreach (Fund::KINDS as $kind) {
        expect($closing[$kind]['cash'] + $closing[$kind]['bank'])->toBe(app(FundBalances::class)->of(Fund::forKind($kind)));
    }

    $this->get(route('admin.cash-book.index', ['month' => '2026-12', 'fund' => 'zakat']))->assertInertia(fn (Assert $page) => $page
        ->where('closing', ['cash' => 0, 'bank' => 4000])->has('funds', 1)->has('entries.data', 1));
});

test('cancelled entries drop out of the book', function (): void {
    aMonthOfMoney();
    $reason = ['reason' => 'Entered by mistake'];
    $this->post(route('admin.expenses.cancel', Expense::sole()), $reason);
    $this->post(route('admin.donations.cancel', Donation::where('amount', 4000)->sole()), $reason);
    $this->post(route('admin.salaries.slips.cancel', SalarySlip::sole()), $reason);
    $this->post(route('admin.cash-book.transfers.cancel', CashTransfer::sole()), $reason);

    $this->get(route('admin.cash-book.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
        ->where('closing', ['cash' => 13200, 'bank' => 20000])->where('paid', 0)->has('entries.data', 2)
        ->where('transfers.0.cancelled', true));
});

test('the month is printed and downloaded', function (): void {
    aMonthOfMoney();

    $this->get(route('admin.cash-book.print', ['month' => '2026-12']))->assertOk()
        ->assertSee('Rs 23,300')->assertSee('Rice')->assertSee('V-000001');
    $csv = $this->get(route('admin.cash-book.export', ['month' => '2026-12']))->assertOk()->streamedContent();
    expect($csv)->toContain('V-000001')->toContain('S-000001')->toContain('R-000001')->toContain('10000');
});

test('a branch sees its own money and no balances, and others see nothing', function (): void {
    aMonthOfMoney();
    openAs($this->mine['main']['admin'], $this->mine['tenant']);

    $this->get(route('admin.cash-book.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
        ->where('opening', null)->where('closing', null)->where('funds', null)
        ->where('received', 2500)->where('paid', 0)->has('entries.data', 2)->has('transfers', 0));
    expect($this->get(route('admin.cash-book.export', ['month' => '2026-12']))->streamedContent())->not->toContain('V-000001');
    $this->post(route('admin.cash-book.transfers.cancel', CashTransfer::sole()), ['reason' => 'Not theirs'])->assertForbidden();

    $theirs = moneyMadrasa('Other');
    openAs($theirs['owner'], $theirs['tenant']);
    $this->get(route('admin.cash-book.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
        ->has('entries.data', 0)->where('closing', ['cash' => 0, 'bank' => 0]));
    $mine = CashTransfer::withoutGlobalScopes()->sole();
    $this->post(route('admin.cash-book.transfers.cancel', $mine), ['reason' => 'Not theirs'])->assertNotFound();

    foreach ([Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] as $role) {
        openAs(member($this->mine['tenant'], $role), $this->mine['tenant']);
        $this->get(route('admin.cash-book.index'))->assertForbidden();
        $this->get(route('admin.cash-book.print'))->assertForbidden();
    }
});
