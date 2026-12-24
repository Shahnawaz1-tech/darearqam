<?php

use App\Models\FinanceAuditLog;
use App\Models\PaymentAccount;
use App\Models\Scopes\TenantScope;
use App\Models\StudentFeeInvoice;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    Storage::fake('public');
    $this->mine = moneyMadrasa('Mine');
    $this->student = $this->mine['main']['student'];
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** Save an account the way the screen sends it. */
function savePay(array $changes = [])
{
    return test()->post(route('admin.fees.payment-accounts.store'), [
        'branch_id' => '', 'bank_name' => 'Meezan Bank', 'account_title' => 'Central account',
        'account_number' => '1111111111', 'iban' => '', 'raast_id' => '', 'password' => 'password', ...$changes,
    ]);
}

function challanOf(StudentFeeInvoice $bill): string
{
    return test()->get(route('admin.documents.fee-vouchers.print', $bill))->assertOk()->getContent();
}

test('only the owner or an admin changes where money goes, with their password, and it is recorded', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);

    foreach ([$this->mine['accountant'], $this->mine['main']['admin'], member($this->mine['tenant'], Tenant::ROLE_STAFF), member($this->mine['tenant'], Tenant::ROLE_PARENT), member($this->mine['tenant'], Tenant::ROLE_STUDENT)] as $user) {
        openAs($user, $this->mine['tenant']);
        savePay()->assertForbidden();
    }
    openAs($this->mine['owner'], $this->mine['tenant']);
    savePay(['password' => 'wrong-password'])->assertSessionHasErrors('password');
    savePay(['password' => ''])->assertSessionHasErrors('password');
    expect(PaymentAccount::query()->count())->toBe(0);

    $admin = member($this->mine['tenant'], Tenant::ROLE_ADMIN);
    openAs($admin, $this->mine['tenant']);
    savePay()->assertSessionHasNoErrors();
    savePay(['account_number' => '2222222222'])->assertSessionHasNoErrors();

    $account = PaymentAccount::query()->sole();
    $log = FinanceAuditLog::query()->where('action', 'payment_account.saved')->orderByDesc('id')->first();
    expect($account)->account_number->toBe('2222222222')->updated_by_name->toBe($admin->name)
        ->and($log)->actor_name->toBe($admin->name)
        ->and($log->details['before']['account_number'])->toBe('1111111111')
        ->and($log->details['after']['account_number'])->toBe('2222222222');

    openAs($this->mine['accountant'], $this->mine['tenant']);
    $this->delete(route('admin.fees.payment-accounts.destroy', $account), ['password' => 'password'])->assertForbidden();
    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->delete(route('admin.fees.payment-accounts.destroy', $account), ['password' => 'wrong-password'])->assertSessionHasErrors('password');
    expect(PaymentAccount::query()->count())->toBe(1);
    $this->delete(route('admin.fees.payment-accounts.destroy', $account), ['password' => 'password'])->assertSessionHasNoErrors();
    expect(PaymentAccount::query()->count())->toBe(0)
        ->and(FinanceAuditLog::query()->where('action', 'payment_account.removed')->sole()->details['before']['account_number'])->toBe('2222222222');
});

test('guessing the password on this form is slowed down', function (): void {
    foreach (range(1, 10) as $try) {
        savePay(['password' => "guess-{$try}"]);
    }

    savePay()->assertTooManyRequests();
    expect(PaymentAccount::query()->count())->toBe(0);
});

test('a mistyped or empty account is refused', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);

    savePay(['iban' => 'PK36 SCBL 0000 0011 2345 6720'])->assertSessionHasErrors('iban');
    savePay(['iban' => 'PK36SCBL000000112345670'])->assertSessionHasErrors('iban');
    savePay(['account_number' => 'call me'])->assertSessionHasErrors('account_number');
    savePay(['raast_id' => 'ali@bank'])->assertSessionHasErrors('raast_id');
    savePay(['bank_name' => ''])->assertSessionHasErrors('bank_name');
    savePay(['account_title' => ''])->assertSessionHasErrors('account_title');
    savePay(['account_number' => ''])->assertSessionHasErrors('account_number');
    expect(PaymentAccount::query()->count())->toBe(0);

    // Typed with an Urdu keyboard, spaces and small letters.
    savePay(['account_number' => '۰۱۰۱-۲۳۴۵۶۷', 'iban' => 'pk36 scbl 0000 0011 2345 6702', 'raast_id' => '03001234567'])->assertSessionHasNoErrors();
    expect(PaymentAccount::query()->sole())->account_number->toBe('0101-234567')->iban->toBe('PK36SCBL0000001123456702')->raast_id->toBe('03001234567');

    // A Raast ID is enough by itself.
    savePay(['bank_name' => '', 'account_number' => '', 'raast_id' => '03001234567'])->assertSessionHasNoErrors();
    expect(PaymentAccount::query()->sole())->account_number->toBeNull()->iban->toBeNull();
});

test('a challan shows its branch account or the madrasa one, never both, and only while unpaid', function (): void {
    savePay(['account_number' => '1111111111'])->assertSessionHasNoErrors();
    savePay(['branch_id' => $this->mine['main']['branch']->id, 'account_title' => 'Main branch account', 'account_number' => '3333333333'])->assertSessionHasNoErrors();
    $owner = $this->mine['owner'];
    $main = billFor($this->student, $owner, 1000, '2026-12', '2026-12-25');
    $second = billFor($this->mine['second']['student'], $owner, 1000, '2026-12', '2026-12-25');

    $sheet = challanOf($main);
    expect($sheet)->toContain('Main branch account')->not->toContain('1111111111')->toContain($main->invoice_number)
        // On the parent copy only.
        ->and(substr_count($sheet, '3333333333'))->toBe(1);
    expect(challanOf($second))->toContain('1111111111', 'How to pay')->not->toContain('3333333333');

    $this->post(route('admin.fees.payments.store', $main), paymentForm(1000))->assertSessionHasNoErrors();
    expect(challanOf($main->fresh()))->not->toContain('3333333333', 'How to pay');
});

test('a QR image is saved again as a new picture, kept for the record when replaced, and removable', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $image = fn (int $size = 300) => UploadedFile::fake()->image('raast.jpg', $size, $size);

    savePay(['qr' => $image(100)])->assertSessionHasErrors('qr');
    savePay(['qr' => UploadedFile::fake()->createWithContent('raast.png', '<?php echo 1;')])->assertSessionHasErrors('qr');

    savePay(['account_number' => '', 'bank_name' => '', 'qr' => $image()])->assertSessionHasNoErrors();
    $first = PaymentAccount::query()->sole()->qr_path;
    expect($first)->toStartWith("tenants/{$this->mine['tenant']->id}/payment/")->toEndWith('.png');
    Storage::disk('public')->assertExists($first);
    expect(challanOf(billFor($this->student, $this->mine['owner'])))->toContain('/storage/'.$first);

    // Saving other details keeps the picture; a new one replaces it.
    savePay()->assertSessionHasNoErrors();
    expect(PaymentAccount::query()->sole()->qr_path)->toBe($first);
    savePay(['qr' => $image(400)])->assertSessionHasNoErrors();
    expect(PaymentAccount::query()->sole()->qr_path)->not->toBe($first);
    Storage::disk('public')->assertExists($first);

    savePay(['account_number' => '', 'bank_name' => '', 'remove_qr' => true])->assertSessionHasErrors('account_number');
    savePay(['remove_qr' => true])->assertSessionHasNoErrors();
    expect(PaymentAccount::query()->sole()->qr_path)->toBeNull();
});

test('parents and students see where to pay only while something is owed', function (): void {
    savePay(['account_number' => '1111111111'])->assertSessionHasNoErrors();
    $parent = member($this->mine['tenant'], Tenant::ROLE_PARENT);
    StudentGuardian::create(['student_id' => $this->student->id, 'user_id' => $parent->id, 'name' => $parent->name, 'relationship' => 'Father']);
    $pupil = member($this->mine['tenant'], Tenant::ROLE_STUDENT);
    $this->student->forceFill(['user_id' => $pupil->id])->save();

    $see = function (?string $number) use ($parent, $pupil): void {
        foreach ([[$parent, route('parent.children.show', $this->student)], [$pupil, route('student.fees')]] as [$user, $url]) {
            openAs($user, $this->mine['tenant']);
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $number === null
                ? $page->where('howToPay', null)
                : $page->where('howToPay.accountNumber', $number)->where('howToPay.title', 'Central account'));
        }
        openAs($this->mine['owner'], $this->mine['tenant']);
    };

    $see(null);
    $bill = billFor($this->student, $this->mine['owner'], 1000, '2026-12', '2026-12-25');
    $see('1111111111');
    $this->post(route('admin.fees.payments.store', $bill), paymentForm(1000))->assertSessionHasNoErrors();
    $see(null);
});

test('the setup screen shows a branch only its own, and another madrasa nothing', function (): void {
    savePay()->assertSessionHasNoErrors();
    savePay(['branch_id' => $this->mine['main']['branch']->id, 'account_number' => '3333333333'])->assertSessionHasNoErrors();
    savePay(['branch_id' => $this->mine['second']['branch']->id, 'account_number' => '4444444444'])->assertSessionHasNoErrors();
    $central = PaymentAccount::query()->where('branch_key', 0)->sole();

    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->get(route('admin.fees.setup'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('payment.canEdit', false)->has('payment.accounts', 2)
        ->where('payment.accounts.0.accountNumber', '1111111111')->where('payment.accounts.1.accountNumber', '3333333333'));

    $theirs = moneyMadrasa('Theirs');
    openAs($theirs['owner'], $theirs['tenant']);
    $this->get(route('admin.fees.setup'))->assertInertia(fn (Assert $page) => $page->has('payment.accounts', 0));
    $this->delete(route('admin.fees.payment-accounts.destroy', $central), ['password' => 'password'])->assertNotFound();
    savePay(['branch_id' => $this->mine['main']['branch']->id])->assertSessionHasErrors('branch_id');
    expect(challanOf(billFor($theirs['main']['student'], $theirs['owner'])))->not->toContain('1111111111', '3333333333', 'How to pay');
    // Its own account is separate, not a change to the first madrasa's.
    savePay(['account_number' => '5555555555'])->assertSessionHasNoErrors();

    $first = PaymentAccount::withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->mine['tenant']->id)->where('branch_key', 0)->sole();
    expect($first->account_number)->toBe('1111111111');
});
