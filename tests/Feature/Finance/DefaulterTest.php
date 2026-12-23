<?php

use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\Tenant;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->student = $this->mine['main']['student'];
    $this->student->forceFill(['guardian_name' => 'Abu Ali', 'guardian_phone' => '0300-1234567'])->save();
    $this->other = $this->mine['second']['student'];
    openAs($this->mine['owner'], $this->mine['tenant']);
    billFor($this->student, $this->mine['owner'], 500, '2026-10', '2026-10-10');
    billFor($this->student, $this->mine['owner'], 300, '2026-12', '2026-12-31');
    billFor($this->other, $this->mine['owner'], 900, '2026-12', '2026-12-31');
});

test('the list shows who is late, what each owes in all and whom to call', function (): void {
    $this->get(route('admin.fees.defaulters.index'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/fee-defaulters')
        ->where('totals', ['students' => 1, 'owed' => 800, 'late' => 500])
        ->where('rows.data.0', fn ($row) => $row['name'] === $this->student->name && $row['bills'] === 2 && $row['late'] === 500
            && $row['owed'] === 800 && $row['oldest'] === '2026-10-10' && $row['phone'] === '0300-1234567' && $row['contact'] === 'Abu Ali'));

    $this->get(route('admin.fees.defaulters.index', ['show' => 'all']))->assertInertia(fn (Assert $page) => $page
        ->where('totals', ['students' => 2, 'owed' => 1700, 'late' => 500])
        ->has('rows.data', 2));

    $this->get(route('admin.fees.defaulters.index', ['show' => 'all', 'class_id' => $this->mine['second']['class']->id, 'search' => $this->other->name]))
        ->assertInertia(fn (Assert $page) => $page->where('totals.owed', 900));
});

test('one payment from the list clears the oldest bill first and empties it', function (): void {
    openAs($this->mine['accountant'], $this->mine['tenant']);

    $this->post(route('admin.fees.students.payments.store', $this->student->id), paymentForm(600))->assertSessionHasNoErrors();

    expect(StudentFeeInvoice::where('student_id', $this->student->id)->orderBy('id')->pluck('paid_amount')->all())->toBe([500, 100]);
    $this->get(route('admin.fees.defaulters.index'))->assertInertia(fn (Assert $page) => $page->where('totals.students', 0));
});

test('a student who left still owes, and a cancelled bill does not count', function (): void {
    $this->student->delete();
    $this->post(route('admin.fees.cancel', StudentFeeInvoice::where('student_id', $this->other->id)->sole()), ['reason' => 'Made twice']);

    $this->get(route('admin.fees.defaulters.index', ['show' => 'all']))->assertInertia(fn (Assert $page) => $page
        ->where('totals', ['students' => 1, 'owed' => 800, 'late' => 500])->where('rows.data.0.left', true));
});

test('the list is printed and downloaded, and a formula in a name stays text', function (): void {
    $this->student->forceFill(['name' => '=HYPERLINK("x")'])->save();

    $csv = $this->get(route('admin.fees.defaulters.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('\'=HYPERLINK')->toContain('0300-1234567')->toContain('800');

    $this->get(route('admin.fees.defaulters.print', ['show' => 'all']))->assertOk()->assertSee('Rs 1,700')->assertSee($this->other->name);
});

test('each branch and each madrasa sees only its own, and others see nothing', function (): void {
    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->get(route('admin.fees.defaulters.index', ['show' => 'all']))->assertInertia(fn (Assert $page) => $page
        ->where('totals', ['students' => 1, 'owed' => 800, 'late' => 500])->where('branches', []));
    $this->get(route('admin.fees.defaulters.index', ['show' => 'all', 'branch_id' => $this->mine['second']['branch']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('totals.students', 0));
    expect($this->get(route('admin.fees.defaulters.export', ['show' => 'all']))->streamedContent())->not->toContain($this->other->name);

    $theirs = moneyMadrasa('Other');
    openAs($theirs['owner'], $theirs['tenant']);
    $this->get(route('admin.fees.defaulters.index', ['show' => 'all']))->assertInertia(fn (Assert $page) => $page->where('totals.students', 0));
    $this->post(route('admin.fees.students.payments.store', $this->student->id), paymentForm(100))->assertNotFound();

    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] as $role) {
        openAs(member($this->mine['tenant'], $role), $this->mine['tenant']);
        $this->get(route('admin.fees.defaulters.index'))->assertForbidden();
        $this->get(route('admin.fees.defaulters.export'))->assertForbidden();
        $this->get(route('admin.fees.defaulters.print'))->assertForbidden();
    }
    expect(Student::withTrashed()->count())->toBeGreaterThan(0);
});
