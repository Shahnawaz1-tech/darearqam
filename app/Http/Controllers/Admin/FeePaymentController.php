<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Services\Finance\FeeLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Money on a fee bill. The office takes payments; taking money off or giving
 * it back needs the owner, an admin, or the branch admin of that branch.
 */
class FeePaymentController extends Controller
{
    use WorksWithMoney;

    public function __construct(private readonly FeeLedger $ledger) {}

    public function store(Request $request, StudentFeeInvoice $invoice): RedirectResponse
    {
        Gate::authorize('manageFees', $invoice->student);
        $payment = $this->ledger->collect($invoice, $this->payment($request), $this->user($request));

        return $this->received($payment);
    }

    /** One amount for everything the student owes, the oldest bill first. */
    public function storeForStudent(Request $request, int $student): RedirectResponse
    {
        $student = Student::withTrashed()->findOrFail($student);
        Gate::authorize('manageFees', $student);
        $payments = $this->ledger->collectAll($student, $this->payment($request), $this->user($request));

        return $this->received($payments->firstOrFail());
    }

    public function reverse(Request $request, StudentFeePayment $payment): RedirectResponse
    {
        Gate::authorize('approveFees', $payment->student);
        $this->ledger->reverse($payment, $this->change($request), $this->user($request));

        return back()->with('success', __('Payment reversed.'));
    }

    public function discount(Request $request, StudentFeeInvoice $invoice): RedirectResponse
    {
        Gate::authorize('approveFees', $invoice->student);
        $this->ledger->discount($invoice, $this->change($request), $this->user($request));

        return back()->with('success', __('Discount given.'));
    }

    public function cancelDiscount(Request $request, StudentFeeDiscount $discount): RedirectResponse
    {
        Gate::authorize('approveFees', $discount->invoice?->student);
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $this->ledger->cancelDiscount($discount, $data['reason'], $this->user($request));

        return back()->with('success', __('Discount cancelled.'));
    }

    /** @return array{amount: int, reason: string, request_key: string} */
    private function change(Request $request): array
    {
        $data = $request->validate(['amount' => $this->amountRule(), 'reason' => $this->reasonRule(), 'request_key' => ['required', 'uuid']]);

        return ['amount' => (int) $data['amount'], 'reason' => $data['reason'], 'request_key' => $data['request_key']];
    }

    private function received(StudentFeePayment $payment): RedirectResponse
    {
        return back()->with('success', __('Payment recorded. Receipt :number', ['number' => $payment->receipt_number]))
            ->with('receipt', route('admin.documents.fee-receipts.print', $payment));
    }
}
