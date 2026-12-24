<?php

namespace App\Services\Finance;

use App\Models\PaymentAccount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\Tenant;
use App\Support\MoneyText;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;

/**
 * Printable challans and receipts. The browser prints them, so Urdu comes out
 * as it appears on screen. Callers authorise.
 */
class FeePrinter
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param Collection<int, StudentFeeInvoice> $bills */
    public function challans(Collection $bills, int $left = 0): Response
    {
        $bills->load(['student.class:id,name', 'items', 'discounts' => fn ($query) => $query->live()]);
        $older = StudentFeeInvoice::query()->owing()->whereIn('student_id', $bills->pluck('student_id')->unique())
            ->orderBy('due_date')->orderBy('id')->get()->groupBy('student_id');

        $accounts = PaymentAccount::byBranch();

        return $this->page('documents.fee-voucher', [
            'sheets' => $bills->map(function (StudentFeeInvoice $bill) use ($older, $accounts): array {
                // What was already owed when this bill was made. Newer bills
                // print on their own challan.
                $arrears = $older->get($bill->student_id, new Collection)->filter(fn (StudentFeeInvoice $other): bool => $other->id < $bill->id)->values();
                // Nothing to pay, nowhere to send money: that would invite paying twice.
                $owes = $bill->cancelled_at === null && $bill->balance + $arrears->sum(fn (StudentFeeInvoice $other): int => $other->balance) > 0;

                return [
                    'bill' => $bill,
                    'arrears' => $arrears,
                    'account' => $owes ? ($accounts->get((int) $bill->branch_id) ?? $accounts->get(0)) : null,
                ];
            }),
            'note' => $this->tenant()->financeSetting('challan_note'),
            'left' => $left,
        ]);
    }

    public function receipt(StudentFeePayment $payment): Response
    {
        $payments = $payment->batch === null
            ? new Collection([$payment])
            : StudentFeePayment::query()->where('batch', $payment->batch)->orderBy('id')->get();
        $payments->load(['invoice', 'student.class:id,name', 'reversals']);

        return $this->page('documents.fee-receipt', [
            'payment' => $payment,
            'payments' => $payments,
            'student' => $payments->first()?->student,
            'left' => (int) StudentFeeInvoice::query()->owing()->where('student_id', $payment->student_id)->get()
                ->sum(fn (StudentFeeInvoice $bill): int => $bill->balance),
        ]);
    }

    /** @param array<string, mixed> $data */
    public function page(string $view, array $data): Response
    {
        return response()
            ->view($view, [
                ...$data,
                'tenant' => $this->tenant(),
                'rtl' => in_array(app()->getLocale(), ['ur', 'ar'], true),
                'money' => MoneyText::rupees(...),
                'month' => MoneyText::month(...),
                'day' => MoneyText::day(...),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->current();
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }
}
