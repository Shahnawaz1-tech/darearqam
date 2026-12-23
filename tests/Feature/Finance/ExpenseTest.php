<?php

use App\Models\Expense;
use App\Models\FinanceAuditLog;
use App\Models\Fund;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('private');
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** @param array<string, mixed> $changes */
function expenseForm(array $changes = []): array
{
    return [
        'spent_on' => '2026-12-18', 'category' => 'Electricity', 'description' => 'December bill', 'payee' => 'Power company',
        'amount' => 1500, 'fund' => 'general', 'method' => 'cash', 'request_key' => (string) Str::uuid(), ...$changes,
    ];
}

test('an expense gets a voucher number and a form sent twice is one expense', function (): void {
    $form = expenseForm(['bill' => UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')]);

    $this->post(route('admin.expenses.store'), $form)->assertSessionHasNoErrors();
    $this->post(route('admin.expenses.store'), $form)->assertSessionHasNoErrors();

    $expense = Expense::sole();
    expect($expense)->number->toBe('V-000001')->amount->toBe(1500)->recorded_by_name->toBe($this->mine['owner']->name)
        ->bill_name->toBe('bill.pdf')->branch_id->toBeNull()
        ->and($expense->bill_path)->toStartWith("tenants/{$this->mine['tenant']->id}/expenses/")
        ->and(FinanceAuditLog::where('action', 'expense.recorded')->count())->toBe(1);
    Storage::disk('private')->assertExists($expense->bill_path);
    expect(Storage::disk('private')->allFiles())->toHaveCount(1);
    $this->get(route('admin.expenses.bill', $expense))->assertOk()->assertDownload('bill.pdf');
    expect(fn () => $expense->delete())->toThrow(LogicException::class);
});

test('the money fields are never changed and cancelling needs a reason', function (): void {
    $this->post(route('admin.expenses.store'), expenseForm());
    $expense = Expense::sole();

    $this->post(route('admin.expenses.update', $expense), ['category' => 'Power', 'description' => 'Corrected words', 'amount' => 1, 'spent_on' => '2020-01-01'])
        ->assertSessionHasNoErrors();
    expect($expense->fresh())->category->toBe('Power')->description->toBe('Corrected words')->amount->toBe(1500)
        ->and($expense->fresh()->spent_on->toDateString())->toBe('2026-12-18');

    $this->post(route('admin.expenses.cancel', $expense), ['reason' => ''])->assertSessionHasErrors('reason');
    openAs($this->mine['accountant'], $this->mine['tenant']);
    $this->post(route('admin.expenses.cancel', $expense), ['reason' => 'Entered twice'])->assertForbidden();
    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->post(route('admin.expenses.cancel', $expense), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();

    expect($expense->fresh())->cancel_reason->toBe('Entered twice')->cancelled_by_name->toBe($this->mine['owner']->name);
    $this->post(route('admin.expenses.update', $expense), ['category' => 'X', 'description' => 'Y'])->assertSessionHasErrors('message');
    $this->get(route('admin.expenses.index'))->assertInertia(fn (Assert $page) => $page->where('total', 0)->has('rows.data', 1));
});

test('nothing is paid from a locked fund or past what a fund holds', function (): void {
    $this->post(route('admin.expenses.store'), expenseForm(['fund' => 'zakat']))->assertSessionHasErrors('fund');
    $this->post(route('admin.expenses.store'), expenseForm(['fund' => 'wajib_sadaqat']))->assertSessionHasErrors('fund');
    $this->post(route('admin.expenses.store'), expenseForm(['fund' => 'atiyat']))->assertSessionHasErrors('amount');
    expect(Expense::count())->toBe(0);

    Fund::forKind('atiyat')->update(['opening_cash' => 2000]);
    $this->post(route('admin.expenses.store'), expenseForm(['fund' => 'atiyat']))->assertSessionHasNoErrors();
    $this->post(route('admin.expenses.store'), expenseForm(['fund' => 'atiyat', 'amount' => 501]))->assertSessionHasErrors('amount');
    $this->post(route('admin.expenses.store'), expenseForm(['fund' => 'atiyat', 'amount' => 500]))->assertSessionHasNoErrors();
    expect(Expense::count())->toBe(2);
});

test('expenses are checked before they are saved', function (): void {
    $other = moneyMadrasa('Other');
    openAs($this->mine['owner'], $this->mine['tenant']);

    $this->post(route('admin.expenses.store'), expenseForm(['spent_on' => '2027-01-01', 'amount' => 0, 'method' => 'barter', 'category' => '']))
        ->assertSessionHasErrors(['spent_on', 'amount', 'method', 'category']);
    $this->post(route('admin.expenses.store'), expenseForm(['branch_id' => $other['main']['branch']->id]))->assertSessionHasErrors('branch_id');
    $this->post(route('admin.expenses.store'), expenseForm(['bill' => UploadedFile::fake()->create('run.exe', 5)]))->assertSessionHasErrors('bill');
    expect(Expense::count())->toBe(0);
});

test('each branch and each madrasa keeps its own expenses', function (): void {
    $this->post(route('admin.expenses.store'), expenseForm(['description' => 'Head office rent']));
    $head = Expense::sole();
    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->post(route('admin.expenses.store'), expenseForm(['branch_id' => $this->mine['second']['branch']->id, 'description' => 'Branch chalk']));
    $mine = Expense::where('description', 'Branch chalk')->sole();

    expect($mine->branch_id)->toBe($this->mine['main']['branch']->id);
    $this->get(route('admin.expenses.index'))->assertInertia(fn (Assert $page) => $page->has('rows.data', 1)->where('total', 1500));
    expect($this->get(route('admin.expenses.export'))->streamedContent())->toContain('Branch chalk')->not->toContain('Head office rent');
    $this->post(route('admin.expenses.cancel', $head), ['reason' => 'Not theirs'])->assertForbidden();
    $this->post(route('admin.expenses.update', $head), ['category' => 'X', 'description' => 'Y'])->assertForbidden();
    $this->get(route('admin.expenses.bill', $head))->assertForbidden();

    $theirs = moneyMadrasa('Other');
    openAs($theirs['owner'], $theirs['tenant']);
    $this->get(route('admin.expenses.index'))->assertInertia(fn (Assert $page) => $page->has('rows.data', 0));
    $this->post(route('admin.expenses.cancel', $mine), ['reason' => 'Not theirs'])->assertNotFound();
    $this->post(route('admin.expenses.update', $mine), ['category' => 'X', 'description' => 'Y'])->assertNotFound();
    $this->get(route('admin.expenses.bill', $mine))->assertNotFound();

    foreach ([Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_COMPUTER_OPERATOR] as $role) {
        openAs(member($this->mine['tenant'], $role), $this->mine['tenant']);
        $this->get(route('admin.expenses.index'))->assertForbidden();
        $this->post(route('admin.expenses.store'), expenseForm())->assertForbidden();
    }
});

test('the list is filtered and printed', function (): void {
    $this->post(route('admin.expenses.store'), expenseForm());
    $this->post(route('admin.expenses.store'), expenseForm(['category' => 'Food', 'description' => 'Rice', 'amount' => 700, 'spent_on' => '2026-11-02']));

    $this->get(route('admin.expenses.index', ['month' => '2026-11']))->assertInertia(fn (Assert $page) => $page->where('total', 700));
    $this->get(route('admin.expenses.index', ['category' => 'Food']))->assertInertia(fn (Assert $page) => $page->where('total', 700));
    $this->get(route('admin.expenses.index', ['search' => 'December']))->assertInertia(fn (Assert $page) => $page->where('total', 1500));
    $this->get(route('admin.expenses.print'))->assertOk()->assertSee('Rs 2,200')->assertSee('Rice');
});
