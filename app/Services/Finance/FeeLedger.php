<?php

namespace App\Services\Finance;

use App\Models\Student;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\StudentFeePaymentReversal;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to a student's fee bills goes through here. Each change locks
 * the bill, writes the history and keeps the paid amount and status correct.
 * Callers authorise first.
 */
class FeeLedger
{
    public function __construct(
        private readonly FinanceNumbers $numbers,
        private readonly FinanceAudit $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * Make one bill by hand. With a month it is that month's fee, and a second
     * one for the same month is refused.
     *
     * @param  array{title: string, amount: int, due_date?: string|null, month?: string|null, note?: string|null}  $data
     */
    public function open(Student $student, array $data, User $by): StudentFeeInvoice
    {
        $month = $data['month'] ?? null;

        try {
            return DB::transaction(function () use ($student, $data, $month, $by): StudentFeeInvoice {
                $invoice = StudentFeeInvoice::create([
                    'student_id' => $student->id,
                    'branch_id' => $student->branch_id,
                    'invoice_number' => $this->numbers->next(FinanceNumbers::CHALLAN),
                    'title' => $data['title'],
                    'subtotal' => $data['amount'],
                    'total' => $data['amount'],
                    'due_date' => $data['due_date'] ?? null,
                    'note' => $data['note'] ?? null,
                    'billing_month' => $month,
                    'charge_key' => $month === null ? null : self::monthKey($month),
                    'created_by' => $by->id,
                    'created_by_name' => $by->name,
                ]);
                $this->audit->record('bill.created', $invoice, $by, $invoice->total);

                return $invoice;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $month === null ? $exception : ValidationException::withMessages([
                'month' => __('This student already has a bill for this month.'),
            ]);
        }
    }

    /** @param array{title: string, amount: int, due_date?: string|null, note?: string|null} $data */
    public function correct(StudentFeeInvoice $invoice, array $data, User $by): void
    {
        DB::transaction(function () use ($invoice, $data, $by): void {
            $invoice = $this->lock($invoice);
            // A challan made from fees keeps their amounts; money comes off as a concession.
            if ($data['amount'] !== $invoice->subtotal && $invoice->items()->exists()) {
                throw ValidationException::withMessages(['amount' => __('This amount comes from the fee setup. Cancel the bill and make it again, or take money off.')]);
            }
            $before = ['title' => $invoice->title, 'amount' => $invoice->subtotal, 'due_date' => $invoice->due_date?->toDateString(), 'note' => $invoice->note];
            $total = $data['amount'] + $invoice->late_fee - $this->discounted($invoice);
            if ($total < $invoice->paid_amount) {
                throw ValidationException::withMessages([
                    'amount' => __('The fee cannot be less than what has already been paid or taken off.'),
                ]);
            }

            $invoice->forceFill([
                'title' => $data['title'],
                'subtotal' => $data['amount'],
                'due_date' => $data['due_date'] ?? null,
                'note' => $data['note'] ?? null,
                // A later due date starts the reminder again.
                'overdue_at' => null,
            ]);
            $this->refresh($invoice);
            $this->audit->record('bill.corrected', $invoice, $by, $data['amount'], ['before' => $before]);
        });
    }

    /**
     * Take a payment for one bill. The same form sent twice is one payment.
     *
     * @param  array{amount: int, paid_at: string, method: string, reference?: string|null, note?: string|null, request_key: string}  $data
     */
    public function collect(StudentFeeInvoice $invoice, array $data, User $by, ?string $batch = null): StudentFeePayment
    {
        return DB::transaction(function () use ($invoice, $data, $by, $batch): StudentFeePayment {
            $invoice = $this->lock($invoice, live: false);
            $same = StudentFeePayment::query()->where('request_key', $data['request_key'])->first();
            if ($same !== null) {
                return $same;
            }
            $this->ensureLive($invoice);
            if ($data['amount'] > $invoice->balance) {
                throw ValidationException::withMessages(['amount' => __('The payment is more than what is left to pay.')]);
            }

            $payment = StudentFeePayment::create([
                'student_id' => $invoice->student_id,
                'branch_id' => $invoice->branch_id,
                'invoice_id' => $invoice->id,
                'receipt_number' => $this->numbers->next(FinanceNumbers::RECEIPT),
                'amount' => $data['amount'],
                'paid_at' => $data['paid_at'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'recorded_by' => $by->id,
                'recorded_by_name' => $by->name,
                'request_key' => $data['request_key'],
                'batch' => $batch,
            ]);
            $this->refresh($invoice);
            $this->audit->record('payment.received', $invoice, $by, $payment->amount, ['receipt' => $payment->receipt_number]);

            return $payment;
        });
    }

    /**
     * Take one amount for everything a student owes. The oldest bill is paid
     * first; each bill gets its own receipt number on one printed receipt.
     *
     * @param  array{amount: int, paid_at: string, method: string, reference?: string|null, note?: string|null, request_key: string}  $data
     * @return Collection<int, StudentFeePayment>
     */
    public function collectAll(Student $student, array $data, User $by): Collection
    {
        return DB::transaction(function () use ($student, $data, $by): Collection {
            $bills = StudentFeeInvoice::query()->owing()->where('student_id', $student->id)
                ->orderByRaw('case when due_date is null then 1 else 0 end')->orderBy('due_date')->orderBy('id')
                ->lockForUpdate()->get();
            $same = StudentFeePayment::query()->where('batch', $data['request_key'])->get();
            if ($same->isNotEmpty()) {
                return $same->toBase();
            }
            if ($data['amount'] > $bills->sum(fn (StudentFeeInvoice $bill): int => $bill->balance)) {
                throw ValidationException::withMessages(['amount' => __('The payment is more than what is left to pay.')]);
            }

            $left = $data['amount'];
            $payments = new Collection;
            foreach ($bills as $bill) {
                $part = min($left, $bill->balance);
                if ($part <= 0) {
                    continue;
                }
                $payments->push($this->collect($bill, [...$data, 'amount' => $part, 'request_key' => "{$data['request_key']}:{$bill->id}"], $by, $data['request_key']));
                $left -= $part;
            }

            return $payments;
        });
    }

    /** @param array{amount: int, reason: string, request_key: string} $data */
    public function reverse(StudentFeePayment $payment, array $data, User $by): void
    {
        DB::transaction(function () use ($payment, $data, $by): void {
            $invoice = $this->lock($payment->invoice()->firstOrFail(), live: false);
            if (StudentFeePaymentReversal::query()->where('request_key', $data['request_key'])->exists()) {
                return;
            }
            $left = $payment->amount - (int) $payment->reversals()->sum('amount');
            if ($data['amount'] > $left) {
                throw ValidationException::withMessages(['amount' => __('Only the part of a payment that has not been reversed can be reversed.')]);
            }

            StudentFeePaymentReversal::create([
                'payment_id' => $payment->id,
                'amount' => $data['amount'],
                'reason' => $data['reason'],
                'reversed_by' => $by->id,
                'reversed_by_name' => $by->name,
                'reversed_on' => $this->context->today()->toDateString(),
                'request_key' => $data['request_key'],
            ]);
            $this->refresh($invoice);
            $this->audit->record('payment.reversed', $invoice, $by, $data['amount'], ['receipt' => $payment->receipt_number, 'reason' => $data['reason']]);
        });
    }

    /** @param array{amount: int, reason: string, request_key: string} $data */
    public function discount(StudentFeeInvoice $invoice, array $data, User $by): void
    {
        DB::transaction(function () use ($invoice, $data, $by): void {
            $invoice = $this->lock($invoice, live: false);
            if (StudentFeeDiscount::query()->where('request_key', $data['request_key'])->exists()) {
                return;
            }
            $this->ensureLive($invoice);
            if ($data['amount'] > $invoice->balance) {
                throw ValidationException::withMessages(['amount' => __('The amount taken off is more than what is left to pay.')]);
            }

            StudentFeeDiscount::create([
                'student_id' => $invoice->student_id,
                'invoice_id' => $invoice->id,
                'reason' => $data['reason'],
                'amount' => $data['amount'],
                'authorized_by' => $by->id,
                'authorized_by_name' => $by->name,
                'request_key' => $data['request_key'],
            ]);
            $this->refresh($invoice);
            $this->audit->record('discount.given', $invoice, $by, $data['amount'], ['reason' => $data['reason']]);
        });
    }

    public function cancelDiscount(StudentFeeDiscount $discount, string $reason, User $by): void
    {
        DB::transaction(function () use ($discount, $reason, $by): void {
            $invoice = $this->lock($discount->invoice()->firstOrFail());
            $discount = StudentFeeDiscount::query()->whereKey($discount->id)->lockForUpdate()->firstOrFail();
            if ($discount->cancelled_at !== null) {
                return;
            }
            $discount->forceFill(['cancelled_at' => now(), 'cancelled_by_name' => $by->name, 'cancel_reason' => $reason])->save();
            $this->refresh($invoice);
            $this->audit->record('discount.cancelled', $invoice, $by, $discount->amount, ['reason' => $reason]);
        });
    }

    /** A bill with money on it cannot be cancelled: reverse the payment first. */
    public function cancel(StudentFeeInvoice $invoice, string $reason, User $by): void
    {
        DB::transaction(function () use ($invoice, $reason, $by): void {
            $invoice = $this->lock($invoice);
            if ($invoice->paid_amount > 0) {
                throw ValidationException::withMessages(['reason' => __('This bill has a payment. Reverse the payment first, then cancel the bill.')]);
            }
            $invoice->forceFill([
                'status' => 'cancelled',
                'charge_key' => null,
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancelled_by_name' => $by->name,
                'cancel_reason' => $reason,
            ])->save();
            // Its fees can be charged again on a new bill.
            $invoice->items()->toBase()->update(['charge_key' => null, 'updated_at' => now()]);
            $this->audit->record('bill.cancelled', $invoice, $by, $invoice->total, ['reason' => $reason]);
        });
    }

    public static function monthKey(string $month): string
    {
        return "m:{$month}";
    }

    private function lock(StudentFeeInvoice $invoice, bool $live = true): StudentFeeInvoice
    {
        $locked = StudentFeeInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
        if ($live) {
            $this->ensureLive($locked);
        }

        return $locked;
    }

    private function ensureLive(StudentFeeInvoice $invoice): void
    {
        if ($invoice->cancelled_at !== null) {
            throw ValidationException::withMessages(['message' => __('This bill was cancelled and cannot be changed.')]);
        }
    }

    private function discounted(StudentFeeInvoice $invoice): int
    {
        return (int) $invoice->discounts()->live()->sum('amount');
    }

    /** Works the totals out again from the payments, reversals and discounts. */
    private function refresh(StudentFeeInvoice $invoice): void
    {
        $paid = (int) $invoice->payments()->sum('amount')
            - (int) StudentFeePaymentReversal::query()->whereIn('payment_id', $invoice->payments()->select('id'))->sum('amount');
        $discount = $this->discounted($invoice);
        $total = $invoice->subtotal + $invoice->late_fee - $discount;

        $invoice->forceFill([
            'paid_amount' => $paid,
            'discount_amount' => $discount,
            'total' => $total,
            'status' => match (true) {
                $invoice->cancelled_at !== null => 'cancelled',
                $total === 0 => 'waived',
                $paid >= $total => 'paid',
                $paid > 0 => 'partial',
                default => 'pending',
            },
        ])->save();
    }
}
