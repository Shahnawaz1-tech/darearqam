<?php

use App\Models\Donation;
use App\Models\Expense;
use App\Models\FeeStructure;
use App\Models\FinanceAuditLog;
use App\Models\SalaryPerson;
use App\Models\SalarySlip;
use App\Models\StudentFeeConcession;
use App\Models\StudentFeeInvoice;
use App\Models\Tenant;
use App\Services\Finance\FeeLedger;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Correcting and removing on the finance pages: what may change, who may change
| it, and that the money itself never does.
*/

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->owner = $this->mine['owner'];
    $this->tenant = $this->mine['tenant'];
    openAs($this->owner, $this->tenant);
});

/** @param array<string, mixed> $changes */
function lessFee(array $changes = []): array
{
    return ['kind' => 'percent', 'value' => 25, 'applies_to' => 'monthly', 'reason' => 'Father passed away', 'starts_on' => '2026-12-01', ...$changes];
}

function giveLess(int $studentId, array $changes = []): StudentFeeConcession
{
    test()->post(route('admin.fees.concessions.store'), lessFee(['student_id' => $studentId, ...$changes]))->assertSessionHasNoErrors();

    return StudentFeeConcession::query()->latest('id')->firstOrFail();
}

function changeLess(StudentFeeConcession $concession, array $changes = []): TestResponse
{
    return test()->put(route('admin.fees.concessions.update', $concession), lessFee($changes));
}

function giftFrom(string $name, array $changes = []): Donation
{
    test()->post(route('admin.donations.store'), [
        'fund' => 'atiyat', 'received_on' => '2026-12-18', 'amount' => 5000, 'method' => 'cash', 'donor_name' => $name,
        'request_key' => (string) Str::uuid(), ...$changes,
    ])->assertSessionHasNoErrors();

    return Donation::query()->latest('id')->firstOrFail();
}

test('a changed concession counts for the next challan and leaves the ones already made', function (): void {
    FeeStructure::create(['name' => 'Tuition', 'frequency' => 'monthly', 'amount' => 1000, 'starts_on' => '2026-12-01', 'is_active' => true]);
    $student = $this->mine['main']['student'];
    $concession = giveLess($student->id);
    $make = fn (string $month) => $this->post(route('admin.fees.challans.store'), ['month' => $month, 'class_id' => $student->class_id])->assertSessionHasNoErrors();
    $total = fn (string $month): int => StudentFeeInvoice::query()->where('student_id', $student->id)->where('billing_month', $month)->sole()->total;

    $make('2026-12');
    changeLess($concession, ['kind' => 'amount', 'value' => 400, 'reason' => 'Two brothers study here'])->assertSessionHasNoErrors();
    $make('2027-01');

    expect($total('2026-12'))->toBe(750)->and($total('2027-01'))->toBe(600)
        ->and($concession->fresh())->kind->toBe('amount')->value->toBe(400)->student_id->toBe($student->id);
    $log = FinanceAuditLog::query()->where('action', 'concession.changed')->sole();
    expect($log->details['before']['value'])->toBe(25)->and($log->details['before']['reason'])->toBe('Father passed away')
        ->and($log->actor_name)->toBe($this->owner->name)->and($log->branch_id)->toBe($student->branch_id);
});

test('a concession is checked when it is changed, and an ended one stays as it was', function (): void {
    $student = $this->mine['main']['student'];
    $early = giveLess($student->id, ['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    $now = giveLess($student->id);

    changeLess($now, ['value' => 101])->assertSessionHasErrors('value');
    changeLess($now, ['reason' => 'No'])->assertSessionHasErrors('reason');
    changeLess($now, ['ends_on' => '2026-01-01'])->assertSessionHasErrors('ends_on');
    changeLess($now, ['starts_on' => '2026-11-15'])->assertSessionHasErrors('starts_on');
    // The student is not part of the form: this never moves to somebody else.
    changeLess($now, ['student_id' => $this->mine['second']['student']->id, 'kind' => 'full', 'value' => null])->assertSessionHasNoErrors();
    expect($now->fresh())->student_id->toBe($student->id)->kind->toBe('full')->value->toBe(0);

    $this->post(route('admin.fees.concessions.end', $now), ['reason' => 'No longer needed']);
    changeLess($now, ['value' => 10])->assertSessionHasErrors('message');
    expect($now->fresh()->kind)->toBe('full')->and($early->fresh()->value)->toBe(25)
        ->and(fn () => $now->fresh()->delete())->toThrow(LogicException::class);
});

test('only an approver of that branch changes a concession', function (): void {
    $concession = giveLess($this->mine['main']['student']->id);
    $other = moneyMadrasa('Other');

    openAs($this->mine['accountant'], $this->tenant);
    changeLess($concession)->assertForbidden();
    openAs($this->mine['second']['admin'], $this->tenant);
    expect(changeLess($concession)->status())->toBeIn([403, 404]);
    openAs($other['owner'], $other['tenant']);
    expect(changeLess($concession)->status())->toBeIn([403, 404]);
    openAs(member($this->tenant, Tenant::ROLE_STAFF), $this->tenant);
    changeLess($concession)->assertForbidden();
    expect(StudentFeeConcession::withoutGlobalScopes()->find($concession->id)->value)->toBe(25);

    openAs($this->mine['main']['admin'], $this->tenant);
    changeLess($concession, ['value' => 50])->assertSessionHasNoErrors();
    expect(StudentFeeConcession::withoutGlobalScopes()->find($concession->id)->value)->toBe(50);
});

test('the giver and the notes of a gift can be corrected, the money cannot', function (): void {
    $gift = giftFrom('Haji Sahb');

    $this->put(route('admin.donations.update', $gift), [
        'donor_name' => 'Haji Sahib', 'donor_phone' => '0300 1234567', 'note' => 'For books',
        'amount' => 1, 'received_on' => '2026-01-01', 'fund' => 'zakat', 'method' => 'bank',
    ])->assertSessionHas('success', 'Donation updated.');

    expect($gift->fresh())->donor_name->toBe('Haji Sahib')->donor_phone->toBe('0300 1234567')->note->toBe('For books')
        ->amount->toBe(5000)->method->toBe('cash')->fund_id->toBe($gift->fund_id)
        ->and($gift->fresh()->received_on->toDateString())->toBe('2026-12-18')
        ->and(FinanceAuditLog::query()->where('action', 'donation.changed')->sole()->details['before']['donor_name'])->toBe('Haji Sahb');

    $this->put(route('admin.donations.update', $gift), ['donor_name' => str_repeat('a', 121)])->assertSessionHasErrors('donor_name');
    $this->post(route('admin.donations.cancel', $gift), ['reason' => 'Entered twice']);
    $this->put(route('admin.donations.update', $gift), ['donor_name' => 'Someone'])->assertSessionHasErrors('message');
    expect($gift->fresh()->donor_name)->toBe('Haji Sahib');
});

test('a gift is corrected only inside its own branch and madrasa', function (): void {
    $gift = giftFrom('Giver', ['branch_id' => $this->mine['main']['branch']->id]);
    $change = fn () => $this->put(route('admin.donations.update', $gift), ['donor_name' => 'Changed']);
    $other = moneyMadrasa('Other');

    openAs($this->mine['second']['admin'], $this->tenant);
    expect($change()->status())->toBeIn([403, 404]);
    openAs($other['owner'], $other['tenant']);
    expect($change()->status())->toBeIn([403, 404]);
    openAs(member($this->tenant, Tenant::ROLE_STAFF), $this->tenant);
    $change()->assertForbidden();
    expect(Donation::withoutGlobalScopes()->find($gift->id)->donor_name)->toBe('Giver');

    openAs($this->mine['main']['admin'], $this->tenant);
    $change()->assertSessionHasNoErrors();
    expect(Donation::withoutGlobalScopes()->find($gift->id)->donor_name)->toBe('Changed');
});

test('someone added by mistake can be removed, someone with a slip stays', function (): void {
    foreach (['Mistake', 'Qari'] as $name) {
        $this->post(route('admin.salaries.people.store'), ['name' => $name, 'monthly_amount' => 20000])->assertSessionHasNoErrors();
    }
    $person = fn (string $name): SalaryPerson => SalaryPerson::query()->where('name', $name)->sole();
    $person('Mistake')->update(['is_active' => false]);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12']);

    $this->get(route('admin.salaries.index'))->assertInertia(fn (Assert $page) => $page
        ->where('people.0.name', 'Qari')->where('people.0.canRemove', false)
        ->where('people.1.name', 'Mistake')->where('people.1.canRemove', true)
        ->where('slips.0.personId', $person('Qari')->id));
    // A cancelled slip is still part of the books.
    $this->post(route('admin.salaries.slips.cancel', SalarySlip::sole()), ['reason' => 'Wrong month']);
    $this->delete(route('admin.salaries.people.destroy', $person('Qari')))->assertSessionHasErrors('message');
    $this->delete(route('admin.salaries.people.destroy', $person('Mistake')))->assertSessionHas('success', 'Mistake removed.');

    expect(SalaryPerson::pluck('name')->all())->toBe(['Qari'])
        ->and(FinanceAuditLog::query()->where('action', 'salary.person.removed')->sole()->details['name'])->toBe('Mistake');
});

test('nobody removes a person they may not set the pay of', function (): void {
    $this->post(route('admin.salaries.people.store'), ['name' => 'Cook', 'monthly_amount' => 9000, 'branch_id' => $this->mine['main']['branch']->id]);
    $cook = SalaryPerson::sole();
    $own = SalaryPerson::create(['name' => 'Admin', 'monthly_amount' => 1000, 'branch_id' => $this->mine['main']['branch']->id, 'user_id' => $this->mine['main']['admin']->id, 'is_active' => true]);
    $remove = fn (SalaryPerson $person) => $this->delete(route('admin.salaries.people.destroy', $person));
    $other = moneyMadrasa('Other');

    openAs($this->mine['accountant'], $this->tenant);
    $remove($cook)->assertForbidden();
    openAs($this->mine['second']['admin'], $this->tenant);
    expect($remove($cook)->status())->toBeIn([403, 404]);
    openAs($other['owner'], $other['tenant']);
    expect($remove($cook)->status())->toBeIn([403, 404]);
    openAs($this->mine['main']['admin'], $this->tenant);
    $remove($own)->assertForbidden();
    expect(SalaryPerson::withoutGlobalScopes()->count())->toBe(2);

    $remove($cook)->assertSessionHasNoErrors();
    expect(SalaryPerson::withoutGlobalScopes()->pluck('name')->all())->toBe(['Admin']);
});

test('the bill list counts each status, today and each class, inside the branch', function (): void {
    $ledger = app(FeeLedger::class);
    ['main' => $main, 'second' => $second] = $this->mine;
    $paid = billFor($main['student'], $this->owner, 1000, '2026-12', '2026-12-10');
    $late = billFor($main['student'], $this->owner, 800, '2026-11', '2026-12-10');
    $part = billFor($second['student'], $this->owner, 600, '2026-12', '2026-12-31');
    $gone = billFor($second['student'], $this->owner, 500, '2026-11', '2026-12-10');
    $ledger->collect($paid, paymentForm(1000), $this->owner);
    $payment = $ledger->collect($part, paymentForm(200), $this->owner);
    $ledger->reverse($payment, ['amount' => 50, 'reason' => 'Counted wrong', 'request_key' => (string) Str::uuid()], $this->owner);
    $ledger->cancel($gone, 'Made twice', $this->owner);

    $this->get(route('admin.fees.index'))->assertInertia(fn (Assert $page) => $page
        ->where('counts', ['all' => 4, 'open' => 2, 'overdue' => 1, 'partial' => 1, 'paid' => 1, 'waived' => 0, 'cancelled' => 1])
        ->where('today', ['amount' => 1150, 'receipts' => 2])
        ->where('byClass', null)->where('canApprove', true)->where('view', ''));
    // The numbers are what each choice then lists.
    foreach (['open' => 2, 'overdue' => 1, 'partial' => 1, 'paid' => 1, 'waived' => 0, 'cancelled' => 1] as $status => $count) {
        $this->get(route('admin.fees.index', ['status' => $status]))->assertInertia(fn (Assert $page) => $page->where('bills.total', $count));
    }
    $this->get(route('admin.fees.index', ['view' => 'classes']))->assertInertia(fn (Assert $page) => $page
        ->has('byClass', 2)
        ->where('byClass.0', ['id' => $main['class']->id, 'name' => $main['class']->name, 'bills' => 2, 'paidBills' => 1, 'billed' => 1800, 'paid' => 1000, 'left' => 800, 'late' => 800])
        ->where('byClass.1', ['id' => $second['class']->id, 'name' => $second['class']->name, 'bills' => 1, 'paidBills' => 0, 'billed' => 600, 'paid' => 150, 'left' => 450, 'late' => 0]));

    openAs($second['admin'], $this->tenant);
    $this->get(route('admin.fees.index', ['view' => 'classes']))->assertInertia(fn (Assert $page) => $page
        ->where('counts.all', 2)->where('today', ['amount' => 150, 'receipts' => 1])->has('byClass', 1)->where('byClass.0.id', $second['class']->id));
    openAs($this->mine['accountant'], $this->tenant);
    $this->get(route('admin.fees.index'))->assertInertia(fn (Assert $page) => $page->where('canApprove', false));
});

test('spending is added up by category and set beside last month', function (): void {
    $spend = fn (string $category, int $amount, string $day, ?int $branch = null) => $this->post(route('admin.expenses.store'), [
        'spent_on' => $day, 'category' => $category, 'description' => 'Paid', 'amount' => $amount, 'fund' => 'general',
        'method' => 'cash', 'branch_id' => $branch, 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();
    $spend('Food', 300, '2026-12-05');
    $spend('Food', 200, '2026-12-06', $this->mine['main']['branch']->id);
    $spend('Rent', 900, '2026-11-01');
    $spend('Rent', 100, '2026-12-01');
    $this->post(route('admin.expenses.cancel', Expense::query()->latest('id')->firstOrFail()), ['reason' => 'Entered twice']);

    $this->get(route('admin.expenses.index'))->assertInertia(fn (Assert $page) => $page
        ->where('count', 3)->where('total', 1400)->where('months', ['current' => 500, 'previous' => 900])
        ->where('byCategory', [
            ['category' => 'Rent', 'entries' => 1, 'amount' => 900],
            ['category' => 'Food', 'entries' => 2, 'amount' => 500],
        ]));
    $this->get(route('admin.expenses.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page->has('byCategory', 1)->where('byCategory.0.amount', 500));

    openAs($this->mine['main']['admin'], $this->tenant);
    $this->get(route('admin.expenses.index'))->assertInertia(fn (Assert $page) => $page
        ->where('total', 200)->where('months', ['current' => 200, 'previous' => 0])->has('byCategory', 1));
});

test('the setup page counts the students of a class and those who pay less today', function (): void {
    $student = $this->mine['main']['student'];
    giveLess($student->id, ['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    giveLess($student->id);
    giveLess($this->mine['second']['student']->id, ['starts_on' => '2027-02-01']);

    $this->get(route('admin.fees.setup'))->assertInertia(fn (Assert $page) => $page
        ->where('standing', 1)->has('classes', 2)->where('classes.0.students', 1)
        ->where('concessions.data.0.canEdit', true));
    openAs($this->mine['second']['admin'], $this->tenant);
    $this->get(route('admin.fees.setup'))->assertInertia(fn (Assert $page) => $page->where('standing', 0)->has('classes', 1));
});

test('the setup page says whether this month has challans in the branch', function (): void {
    ['main' => $main, 'second' => $second] = $this->mine;
    $billed = fn (bool $is) => $this->get(route('admin.fees.setup'))->assertInertia(fn (Assert $page) => $page->where('billed', $is));
    billFor($main['student'], $this->owner, 1000, '2026-11', '2026-11-10');
    $billed(false);
    $bill = billFor($main['student'], $this->owner, 1000, '2026-12', '2026-12-10');
    $billed(true);

    openAs($second['admin'], $this->tenant);
    $billed(false);
    openAs($this->owner, $this->tenant);
    app(FeeLedger::class)->cancel($bill, 'Made twice', $this->owner);
    $billed(false);
});

test('the cash book says what each fund holds in cash and in the bank, not to a branch', function (): void {
    giftFrom('Haji Karim');
    giftFrom('Bank gift', ['method' => 'bank', 'amount' => 700]);
    $this->post(route('admin.cash-book.transfers.store'), [
        'fund' => 'atiyat', 'source' => 'cash', 'amount' => 1200, 'moved_on' => '2026-12-20', 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    // An older month on the screen still shows what is held today.
    foreach (['2026-12', '2026-10'] as $month) {
        $this->get(route('admin.cash-book.index', ['month' => $month]))->assertInertia(fn (Assert $page) => $page
            ->where('held.atiyat', ['cash' => 3800, 'bank' => 1900])->where('held.zakat', ['cash' => 0, 'bank' => 0]));
    }
    openAs($this->mine['main']['admin'], $this->tenant);
    $this->get(route('admin.cash-book.index'))->assertInertia(fn (Assert $page) => $page->where('held', null));
});
