<?php

use App\Models\Branch;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentFeeConcession;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeeInvoiceItem;
use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->student = $this->mine['main']['student'];
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** @param array<string, mixed> $changes */
function fee(string $name, int $amount, string $frequency = 'monthly', array $changes = []): FeeStructure
{
    return FeeStructure::create(['name' => $name, 'amount' => $amount, 'frequency' => $frequency, 'starts_on' => '2026-01-01', ...$changes]);
}

function makeChallans(string $month = '2026-12', array $more = []): array
{
    return ['month' => $month, 'due_date' => "{$month}-10", ...$more];
}

test('challans add up every matching fee and running twice adds nobody', function (): void {
    fee('Tuition', 1000, 'monthly', ['class_id' => $this->mine['main']['class']->id]);
    fee('Transport', 300);
    fee('Old fee', 50, 'monthly', ['ends_on' => '2026-11-30']);
    fee('Later fee', 70, 'monthly', ['starts_on' => '2027-01-01']);
    fee('Stopped fee', 90, 'monthly', ['is_active' => false]);

    $this->post(route('admin.fees.challans.store'), makeChallans())->assertSessionHasNoErrors();
    $this->post(route('admin.fees.challans.store'), makeChallans())->assertSessionHas('success', 'Challans made: 0. Already had one: 2. Nothing to charge: 0.');

    expect(StudentFeeInvoice::count())->toBe(2);
    $main = StudentFeeInvoice::where('student_id', $this->student->id)->sole();
    expect($main)->total->toBe(1300)->billing_month->toBe('2026-12')->title->toBe('Fee for December 2026')
        ->branch_id->toBe($this->mine['main']['branch']->id)
        ->and($main->due_date->toDateString())->toBe('2026-12-10')
        ->and($main->lines())->toBe([['name' => 'Tuition', 'amount' => 1000], ['name' => 'Transport', 'amount' => 300]])
        ->and(StudentFeeInvoice::where('student_id', $this->mine['second']['student']->id)->sole()->total)->toBe(300);

    // The database itself refuses the same fee twice.
    $item = StudentFeeInvoiceItem::query()->firstOrFail();
    $copy = collect($item->getAttributes())->except('id')->all();
    expect(fn () => DB::table('student_fee_invoice_items')->insert($copy))->toThrow(QueryException::class);
});

test('a yearly fee comes once in each fee year and a one time fee once ever', function (): void {
    fee('Annual fund', 500, 'yearly', ['starts_on' => '2026-10-01']);
    fee('Books', 200, 'once', ['starts_on' => '2026-11-01']);
    $totals = function (string $month): array {
        $this->post(route('admin.fees.challans.store'), makeChallans($month))->assertSessionHasNoErrors();

        return StudentFeeInvoice::where('billing_month', $month)->where('student_id', $this->student->id)->pluck('total')->all();
    };

    expect($totals('2026-10'))->toBe([500])
        ->and($totals('2026-11'))->toBe([200])
        ->and($totals('2026-12'))->toBe([]);

    $this->travelTo('2027-10-05 10:00:00');
    expect($totals('2027-10'))->toBe([500]);
});

test('an admission fee is charged only to students admitted after it starts', function (): void {
    fee('Admission', 2000, 'once', ['starts_on' => '2026-06-01', 'new_students_only' => true]);
    $new = Student::create(['name' => 'New', 'status' => 'active', 'admission_date' => '2026-12-01']);
    $later = Student::create(['name' => 'Next month', 'status' => 'active', 'admission_date' => '2027-01-03']);
    Student::create(['name' => 'Left', 'status' => 'left', 'admission_date' => '2026-12-01']);

    $this->post(route('admin.fees.challans.store'), makeChallans());

    expect(StudentFeeInvoice::pluck('student_id')->all())->toBe([$new->id]);
});

test('cancelling a challan lets the month be made again', function (): void {
    fee('Books', 200, 'once');
    $this->post(route('admin.fees.challans.store'), makeChallans());
    $bill = StudentFeeInvoice::where('student_id', $this->student->id)->sole();

    $this->patch(route('admin.fees.update', $bill), ['title' => 'Fee', 'amount' => 100])->assertSessionHasErrors('amount');
    $this->post(route('admin.fees.cancel', $bill), ['reason' => 'Wrong amount'])->assertSessionHasNoErrors();
    $this->post(route('admin.fees.challans.store'), makeChallans());

    expect(StudentFeeInvoice::where('student_id', $this->student->id)->live()->sole()->total)->toBe(200);
});

test('a concession comes off new challans', function (string $kind, int $value, string $applies, int $off): void {
    fee('Tuition', 1001);
    fee('Books', 500, 'once');
    $form = ['student_id' => $this->student->id, 'kind' => $kind, 'value' => $value, 'applies_to' => $applies, 'reason' => 'Orphan child', 'starts_on' => '2026-12-01'];
    $this->post(route('admin.fees.concessions.store'), $form)->assertSessionHasNoErrors();
    $this->post(route('admin.fees.concessions.store'), $form)->assertSessionHasErrors('student_id');

    $this->post(route('admin.fees.challans.store'), makeChallans());

    $bill = StudentFeeInvoice::where('student_id', $this->student->id)->sole();
    expect($bill)->subtotal->toBe(1501)->discount_amount->toBe($off)->total->toBe(1501 - $off)
        ->status->toBe($off === 1501 ? 'waived' : 'pending')
        ->and($bill->discounts()->sole()->reason)->toBe('Orphan child');
})->with([
    'everything' => ['full', 0, 'all', 1501],
    'half of the monthly fee' => ['percent', 50, 'monthly', 501],
    'a fixed amount' => ['amount', 300, 'monthly', 300],
    'never more than the fee' => ['amount', 5000, 'monthly', 1001],
]);

test('a concession that has ended or not begun takes nothing off', function (): void {
    fee('Tuition', 1000);
    $give = fn (array $changes) => $this->post(route('admin.fees.concessions.store'), [
        'student_id' => $this->student->id, 'kind' => 'full', 'applies_to' => 'monthly', 'reason' => 'Checked by office', 'starts_on' => '2027-02-01', ...$changes,
    ]);
    $give([])->assertSessionHasNoErrors();
    $give(['starts_on' => '2026-01-01', 'ends_on' => '2026-11-30'])->assertSessionHasNoErrors();
    $give(['starts_on' => '2026-12-01', 'ends_on' => '2027-01-31'])->assertSessionHasNoErrors();
    $current = StudentFeeConcession::query()->whereDate('starts_on', '2026-12-01')->sole();
    $this->post(route('admin.fees.concessions.end', $current), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('admin.fees.concessions.end', $current), ['reason' => 'No longer needed'])->assertSessionHasNoErrors();

    $this->post(route('admin.fees.challans.store'), makeChallans());

    expect(StudentFeeInvoice::where('student_id', $this->student->id)->sole()->total)->toBe(1000)
        ->and($current->fresh()->ended_by_name)->toBe($this->mine['owner']->name);
});

test('the preview shows what would happen and makes nothing', function (): void {
    fee('Tuition', 1000, 'monthly', ['class_id' => $this->mine['main']['class']->id]);
    billFor($this->student, $this->mine['owner'], 10, '2026-11');
    openAs($this->mine['accountant'], $this->mine['tenant']);

    $this->get(route('admin.fees.index', ['plan_month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
        ->missing('plan')
        ->reloadOnly('plan', fn (Assert $reload) => $reload
            ->where('plan.students', 1)->where('plan.total', 1000)->where('plan.without', 1)->where('plan.heads.0.name', 'Tuition')));

    expect(StudentFeeInvoice::count())->toBe(1);
});

test('a branch person bills only their branch and cannot set a fee for another', function (): void {
    fee('Tuition', 1000);
    openAs($this->mine['main']['admin'], $this->mine['tenant']);

    $this->post(route('admin.fees.challans.store'), makeChallans('2026-12', ['branch_id' => $this->mine['second']['branch']->id]));
    expect(StudentFeeInvoice::count())->toBe(0);
    $this->post(route('admin.fees.challans.store'), makeChallans());
    expect(StudentFeeInvoice::pluck('student_id')->all())->toBe([$this->student->id]);

    $form = ['name' => 'Branch fee', 'frequency' => 'monthly', 'amount' => 100, 'starts_on' => '2026-12-01'];
    $this->post(route('admin.fees.structures.store'), [...$form, 'class_id' => $this->mine['second']['class']->id])->assertForbidden();
    // Whatever branch is sent, theirs is used.
    $this->post(route('admin.fees.structures.store'), [...$form, 'branch_id' => null])->assertSessionHasNoErrors();
    expect(FeeStructure::where('name', 'Branch fee')->sole()->branch_id)->toBe($this->mine['main']['branch']->id);

    $everyone = FeeStructure::where('name', 'Tuition')->sole();
    $this->put(route('admin.fees.structures.update', $everyone), $form)->assertForbidden();
    $this->delete(route('admin.fees.structures.destroy', $everyone))->assertForbidden();
    $this->post(route('admin.fees.concessions.store'), [
        'student_id' => $this->mine['second']['student']->id, 'kind' => 'full', 'applies_to' => 'all', 'reason' => 'Another branch', 'starts_on' => '2026-12-01',
    ])->assertForbidden();
    $this->put(route('admin.fees.settings.update'), ['due_day' => 5])->assertForbidden();
});

test('the accountant makes challans and reads the setup but changes nothing in it', function (): void {
    $structure = fee('Tuition', 1000);
    openAs($this->mine['accountant'], $this->mine['tenant']);
    $form = ['name' => 'Tuition', 'frequency' => 'monthly', 'amount' => 1, 'starts_on' => '2026-01-01'];

    $this->get(route('admin.fees.setup'))->assertInertia(fn (Assert $page) => $page
        ->where('canApprove', false)->where('canSettings', false)->where('structures.0.canEdit', false));
    $this->post(route('admin.fees.structures.store'), $form)->assertForbidden();
    $this->put(route('admin.fees.structures.update', $structure), $form)->assertForbidden();
    $this->post(route('admin.fees.concessions.store'), [
        'student_id' => $this->student->id, 'kind' => 'full', 'applies_to' => 'all', 'reason' => 'Trying it', 'starts_on' => '2026-12-01',
    ])->assertForbidden();
    $this->post(route('admin.fees.challans.store'), makeChallans())->assertSessionHasNoErrors();
    expect(StudentFeeInvoice::count())->toBe(2)->and($structure->fresh()->amount)->toBe(1000);
});

test('fee setup is checked and kept inside the madrasa', function (): void {
    $other = moneyMadrasa('Other');
    $theirs = fee('Their tuition', 900);
    openAs($this->mine['owner'], $this->mine['tenant']);
    $form = ['name' => 'Tuition', 'frequency' => 'monthly', 'amount' => 100, 'starts_on' => '2026-12-01'];

    $this->post(route('admin.fees.structures.store'), [...$form, 'class_id' => $other['main']['class']->id])->assertSessionHasErrors('class_id');
    $this->post(route('admin.fees.structures.store'), [...$form, 'branch_id' => $other['main']['branch']->id])->assertSessionHasErrors('branch_id');
    $this->post(route('admin.fees.structures.store'), [...$form, 'frequency' => 'weekly', 'ends_on' => '2026-01-01'])->assertSessionHasErrors(['frequency', 'ends_on']);
    $this->post(route('admin.fees.structures.store'), [...$form, 'branch_id' => $this->mine['second']['branch']->id, 'class_id' => $this->mine['main']['class']->id])->assertSessionHasErrors('class_id');
    $this->put(route('admin.fees.structures.update', $theirs), $form)->assertNotFound();
    $this->delete(route('admin.fees.structures.destroy', $theirs))->assertNotFound();
    $this->post(route('admin.fees.concessions.store'), [
        'student_id' => $other['main']['student']->id, 'kind' => 'full', 'applies_to' => 'all', 'reason' => 'Not ours', 'starts_on' => '2026-12-01',
    ])->assertSessionHasErrors('student_id');

    $this->post(route('admin.fees.challans.store'), makeChallans())->assertSessionHas('success', 'Challans made: 0. Already had one: 0. Nothing to charge: 2.');
    $this->post(route('admin.fees.challans.store'), makeChallans('2027-06'))->assertSessionHasErrors('month');
});

test('a used fee is switched off and never removed', function (): void {
    $used = fee('Tuition', 1000);
    $unused = fee('Spare', 5, 'once', ['starts_on' => '2027-05-01']);
    $this->post(route('admin.fees.challans.store'), makeChallans());
    $form = ['name' => 'Tuition', 'amount' => 1200, 'frequency' => 'monthly', 'starts_on' => '2026-01-01'];

    $this->delete(route('admin.fees.structures.destroy', $used))->assertSessionHasErrors('message');
    $this->put(route('admin.fees.structures.update', $used), [...$form, 'frequency' => 'once'])->assertSessionHasErrors('frequency');
    $this->put(route('admin.fees.structures.update', $used), [...$form, 'is_active' => false])->assertSessionHasNoErrors();
    $this->delete(route('admin.fees.structures.destroy', $unused))->assertSessionHasNoErrors();
    $this->delete(route('admin.classes.destroy', $this->mine['main']['class']))->assertStatus(422);

    // Bills already made keep the old amount.
    expect(StudentFeeInvoice::query()->pluck('total')->unique()->all())->toBe([1000])
        ->and(FeeStructure::count())->toBe(1);
});

test('a class or branch with a fee is kept', function (): void {
    $branch = Branch::factory()->create(['madrasa_id' => $this->mine['main']['branch']->madrasa_id, 'tenant_id' => $this->mine['tenant']->id]);
    fee('Branch fee', 10, 'monthly', ['branch_id' => $branch->id]);

    $this->delete(route('admin.branches.destroy', $branch))->assertSessionHasErrors();
    expect(Branch::whereKey($branch->id)->exists())->toBeTrue();
});

test('many challans print together with the arrears, in Urdu as well', function (): void {
    fee('Tuition', 1000);
    billFor($this->student, $this->mine['owner'], 400, '2026-11', '2026-11-10');
    $this->post(route('admin.fees.challans.store'), makeChallans());
    $this->put(route('admin.fees.settings.update'), ['due_day' => 15, 'challan_note' => 'Pay at the office'])->assertSessionHasNoErrors();

    $this->get(route('admin.fees.challans.print', ['month' => '2026-12']))->assertOk()
        ->assertSee('CH-000002')->assertSee('CH-000003')->assertSee('Rs 1,400')->assertSee('Pay at the office')->assertSee('Tuition');
    $this->get(route('admin.fees.challans.print', ['month' => '2026-12', 'class_id' => $this->mine['second']['class']->id]))
        ->assertOk()->assertDontSee($this->student->name);
    $this->get(route('admin.fees.challans.print', ['month' => '2026-09']))->assertNotFound();
    $this->post(route('locale.update'), ['locale' => 'ur']);
    $this->get(route('admin.fees.challans.print', ['month' => '2026-12']))->assertOk()->assertSee('dir="rtl"', false)->assertSee('فیس چالان');

    openAs(member($this->mine['tenant'], Tenant::ROLE_STUDENT), $this->mine['tenant']);
    $this->get(route('admin.fees.challans.print', ['month' => '2026-12']))->assertForbidden();
});
