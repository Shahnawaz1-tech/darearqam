<?php

use App\Models\Fund;
use App\Models\SalaryPerson;
use App\Models\SalarySlip;
use App\Models\Tenant;
use App\Services\Finance\FundBalances;
use App\Support\NavigationPermissions;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->teacher = member($this->mine['tenant'], Tenant::ROLE_STAFF);
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** @param array<string, mixed> $changes */
function payee(string $name, int $amount, array $changes = []): SalaryPerson
{
    test()->post(route('admin.salaries.people.store'), ['name' => $name, 'monthly_amount' => $amount, ...$changes])->assertSessionHasNoErrors();

    return SalaryPerson::where('name', $name)->sole();
}

/** @param array<string, mixed> $changes */
function payment(array $changes = []): array
{
    return ['paid_on' => '2026-12-19', 'method' => 'cash', 'fund' => 'general', ...$changes];
}

test('each person gets one slip a month and running it again adds only the new', function (): void {
    $teacher = payee('Qari', 20000, ['user_id' => $this->teacher->id]);
    payee('Cook', 12000);
    payee('Gone', 5000)->update(['is_active' => false]);

    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12'])->assertSessionHas('success', 'Slips made: 2.');
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12'])->assertSessionHas('success', 'Slips made: 0.');

    expect(SalarySlip::count())->toBe(2)->and(SalarySlip::pluck('number')->all())->toBe(['S-000001', 'S-000002']);
    $copy = collect(SalarySlip::query()->firstOrFail()->getAttributes())->except(['id', 'number'])->put('number', 'S-9')->all();
    expect(fn () => DB::table('salary_slips')->insert($copy))->toThrow(QueryException::class)
        ->and(fn () => SalarySlip::query()->firstOrFail()->delete())->toThrow(LogicException::class)
        ->and($teacher->user_id)->toBe($this->teacher->id);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2027-06'])->assertSessionHasErrors('month');
});

test('additions and deductions change the pay, and a paid slip stays as it is', function (): void {
    payee('Qari', 20000);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12']);
    $slip = SalarySlip::sole();
    $change = fn (array $data) => $this->put(route('admin.salaries.slips.update', $slip), ['additions' => 0, 'deductions' => 0, ...$data]);

    $change(['additions' => 1000])->assertSessionHasErrors('additions_note');
    $change(['deductions' => 30000, 'deductions_note' => 'Absent'])->assertSessionHasErrors('deductions');
    $change(['additions' => 1000, 'additions_note' => 'Extra class', 'deductions' => 500, 'deductions_note' => 'Absent'])->assertSessionHasNoErrors();
    expect($slip->fresh()->net)->toBe(20500);

    $this->post(route('admin.salaries.slips.pay', $slip), payment(['paid_on' => '2027-01-01']))->assertSessionHasErrors('paid_on');
    $this->post(route('admin.salaries.slips.pay', $slip), payment())->assertSessionHas('success');
    $this->post(route('admin.salaries.slips.pay', $slip), payment());
    expect($slip->fresh())->status->toBe('paid')->paid_by_name->toBe($this->mine['owner']->name)
        ->and(app(FundBalances::class)->of(Fund::forKind('general')))->toBe(-20500);
    $change([])->assertSessionHasErrors('message');

    // Cancelling takes it out of the books and the month can be made again.
    $this->post(route('admin.salaries.slips.cancel', $slip), ['reason' => 'Paid wrong person'])->assertSessionHasNoErrors();
    expect(app(FundBalances::class)->of(Fund::forKind('general')))->toBe(0);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12'])->assertSessionHas('success', 'Slips made: 1.');
});

test('paying all drafts is checked against the fund and locked funds pay nothing', function (): void {
    payee('Qari', 20000);
    payee('Cook', 12000);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12']);
    $all = fn (string $fund) => $this->post(route('admin.salaries.pay'), payment(['month' => '2026-12', 'fund' => $fund]));

    $all('zakat')->assertSessionHasErrors('fund');
    Fund::forKind('atiyat')->update(['opening_bank' => 25000]);
    $all('atiyat')->assertSessionHasErrors('amount');
    expect(SalarySlip::query()->paid()->count())->toBe(0);
    $all('general')->assertSessionHas('success', 'Salaries paid: 2.');
    $all('general')->assertSessionHas('success', 'Salaries paid: 0.');
});

test('the accountant pays but does not set pay, and nobody below an admin touches their own', function (): void {
    $accountant = $this->mine['accountant'];
    $own = payee('Accountant', 18000, ['user_id' => $accountant->id]);
    payee('Cook', 12000);
    openAs($accountant, $this->mine['tenant']);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12'])->assertSessionHasNoErrors();
    $mine = SalarySlip::where('person_id', $own->id)->sole();
    $cook = SalarySlip::where('person_id', '!=', $own->id)->sole();

    $this->post(route('admin.salaries.people.store'), ['name' => 'Friend', 'monthly_amount' => 90000])->assertForbidden();
    $this->put(route('admin.salaries.people.update', $own), ['name' => 'Accountant', 'monthly_amount' => 90000])->assertForbidden();
    $this->put(route('admin.salaries.slips.update', $cook), ['additions' => 5, 'additions_note' => 'x', 'deductions' => 0])->assertForbidden();
    $this->post(route('admin.salaries.slips.cancel', $cook), ['reason' => 'Trying it'])->assertForbidden();
    $this->post(route('admin.salaries.slips.pay', $mine), payment())->assertForbidden();
    $this->post(route('admin.salaries.pay'), payment(['month' => '2026-12']))->assertSessionHas('success', 'Salaries paid: 1.');
    expect($mine->fresh()->status)->toBe('draft')->and($cook->fresh()->status)->toBe('paid');

    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->post(route('admin.salaries.people.store'), ['name' => 'Me', 'monthly_amount' => 1, 'user_id' => $this->mine['main']['admin']->id])
        ->assertSessionHasErrors('user_id');
});

test('everyone reads only their own paid slips', function (): void {
    payee('Qari', 20000, ['user_id' => $this->teacher->id]);
    payee('Cook', 12000);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12']);
    $slips = SalarySlip::with('person')->get();
    $theirs = $slips->firstWhere('person.name', 'Qari');
    $cooks = $slips->firstWhere('person.name', 'Cook');

    openAs($this->teacher, $this->mine['tenant']);
    $this->get(route('my.salary.index'))->assertInertia(fn (Assert $page) => $page->component('my-salary')->has('slips', 0));
    $this->get(route('my.salary.print', $theirs->id))->assertNotFound();
    expect(app(NavigationPermissions::class)->for($this->teacher)['salary.own'])->toBeTrue();

    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->post(route('admin.salaries.pay'), payment(['month' => '2026-12']));

    openAs($this->teacher, $this->mine['tenant']);
    $this->get(route('my.salary.index'))->assertInertia(fn (Assert $page) => $page->has('slips', 1)->where('slips.0.net', 20000));
    $this->get(route('my.salary.print', $theirs->id))->assertOk()->assertSee('Rs 20,000')->assertSee('Qari');
    $this->get(route('my.salary.print', $cooks->id))->assertNotFound();
    $this->get(route('admin.salaries.index'))->assertForbidden();
    $this->get(route('admin.salaries.slips.print', $cooks))->assertForbidden();

    openAs(member($this->mine['tenant'], Tenant::ROLE_PARENT), $this->mine['tenant']);
    $this->get(route('my.salary.index'))->assertForbidden();
});

test('salaries stay inside the branch and the madrasa', function (): void {
    $head = payee('Head office', 30000);
    $second = payee('Second teacher', 15000, ['branch_id' => $this->mine['second']['branch']->id]);
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12']);
    $slip = SalarySlip::where('person_id', $second->id)->sole();

    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $mine = payee('Main teacher', 10000, ['branch_id' => $this->mine['second']['branch']->id]);
    expect($mine->branch_id)->toBe($this->mine['main']['branch']->id);
    $this->get(route('admin.salaries.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page->has('people', 1)->has('slips', 0));
    $this->put(route('admin.salaries.people.update', $head), ['name' => 'Head office', 'monthly_amount' => 1])->assertForbidden();
    $this->post(route('admin.salaries.slips.pay', $slip), payment())->assertForbidden();
    $this->post(route('admin.salaries.slips.cancel', $slip), ['reason' => 'Not theirs'])->assertForbidden();

    $other = moneyMadrasa('Other');
    openAs($other['owner'], $other['tenant']);
    $this->get(route('admin.salaries.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page->has('people', 0)->has('slips', 0));
    $this->post(route('admin.salaries.slips.pay', $slip), payment())->assertNotFound();
    $this->put(route('admin.salaries.people.update', $head), ['name' => 'X', 'monthly_amount' => 1])->assertNotFound();
    $this->post(route('admin.salaries.people.store'), ['name' => 'Borrowed', 'monthly_amount' => 1, 'user_id' => $this->teacher->id])
        ->assertSessionHasErrors('user_id');
    expect(app(TenantContext::class)->current()?->getKey())->toBe($other['tenant']->id);
});

test('the month is printed and downloaded', function (): void {
    payee('Qari', 20000);
    $this->get(route('admin.salaries.print', ['month' => '2026-12']))->assertNotFound();
    $this->post(route('admin.salaries.slips.store'), ['month' => '2026-12']);

    $this->get(route('admin.salaries.print', ['month' => '2026-12']))->assertOk()->assertSee('S-000001')->assertSee('Rs 20,000');
    expect($this->get(route('admin.salaries.export', ['month' => '2026-12']))->streamedContent())->toContain('Qari')->toContain('S-000001');
});
