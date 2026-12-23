<?php

namespace App\Services\Finance;

use App\Models\CashTransfer;
use App\Models\Donation;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\SalarySlip;
use App\Models\StudentFeePayment;
use App\Models\StudentFeePaymentReversal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Every movement of money, read from the records themselves, so it cannot
 * disagree with them. Cancelled entries are left out; a reversed fee payment
 * shows as money going out on the day it was reversed. Anything not paid in
 * cash counts as bank.
 *
 * @phpstan-type Entry array{key: string, date: string, type: string, number: string|null, details: string|null, category: string|null, fund: string, channel: string, in: int, out: int}
 * @phpstan-type Line array{key: string, date: string, type: string, number: string|null, details: string|null, category: string|null, fund: string, channel: string, in: int, out: int, cash: int|null, bank: int|null}
 */
class CashBook
{
    /**
     * What was in hand at the start of a day, for each fund.
     *
     * @return array<string, array{cash: int, bank: int}>
     */
    public function opening(string $day): array
    {
        $kinds = Fund::query()->pluck('kind', 'id');
        /** @var array{cash: array<string, int>, bank: array<string, int>} $held */
        $held = ['cash' => [], 'bank' => []];
        $add = function (string $kind, ?string $method, int $amount) use (&$held): void {
            $channel = $method === 'cash' ? 'cash' : 'bank';
            $held[$channel][$kind] = ($held[$channel][$kind] ?? 0) + $amount;
        };
        foreach (Fund::query()->get() as $fund) {
            $add($fund->kind, 'cash', $fund->opening_cash);
            $add($fund->kind, 'bank', $fund->opening_bank);
        }

        foreach (StudentFeePayment::query()->whereDate('paid_at', '<', $day)->toBase()->selectRaw('method, sum(amount) as total')->groupBy('method')->get() as $row) {
            $add(Fund::GENERAL, $row->method, (int) $row->total);
        }
        foreach (StudentFeePaymentReversal::query()->join('student_fee_payments as paid', 'paid.id', '=', 'student_fee_payment_reversals.payment_id')
            ->whereDate('reversed_on', '<', $day)->toBase()
            ->selectRaw('paid.method as method, sum(student_fee_payment_reversals.amount) as total')->groupBy('paid.method')->get() as $row) {
            $add(Fund::GENERAL, $row->method, -(int) $row->total);
        }
        $sources = [
            [Donation::query()->live()->whereDate('received_on', '<', $day), 'amount', 1],
            [Expense::query()->live()->whereDate('spent_on', '<', $day), 'amount', -1],
            [SalarySlip::query()->paid()->whereDate('paid_on', '<', $day), 'net', -1],
        ];
        foreach ($sources as [$query, $column, $sign]) {
            foreach ($query->toBase()->selectRaw("fund_id, method, sum({$column}) as total")->groupBy('fund_id', 'method')->get() as $row) {
                $add((string) $kinds[$row->fund_id], $row->method, $sign * (int) $row->total);
            }
        }
        foreach (CashTransfer::query()->live()->whereDate('moved_on', '<', $day)->toBase()->selectRaw('fund_id, source, sum(amount) as total')->groupBy('fund_id', 'source')->get() as $row) {
            $kind = (string) $kinds[$row->fund_id];
            $add($kind, $row->source, -(int) $row->total);
            $add($kind, $row->source === 'cash' ? 'bank' : 'cash', (int) $row->total);
        }

        $balances = [];
        foreach (Fund::KINDS as $kind) {
            $balances[$kind] = ['cash' => $held['cash'][$kind] ?? 0, 'bank' => $held['bank'][$kind] ?? 0];
        }

        return $balances;
    }

    /**
     * The movements of a period, oldest first.
     *
     * @param  int|null  $branchId  Only this branch. Null is the whole madrasa.
     * @return list<Entry>
     */
    public function entries(string $from, string $to, ?int $branchId): array
    {
        $kinds = Fund::query()->pluck('kind', 'id');
        $entries = [];
        $add = function (string $type, int $id, mixed $date, ?string $number, ?string $details, string $fund, ?string $method, int $amount, ?string $category = null) use (&$entries): void {
            $day = substr((string) $date, 0, 10);
            $entries[] = [
                'key' => "{$type}-{$id}".($amount > 0 ? '-in' : '-out'),
                'date' => $day,
                'type' => $type,
                'number' => $number,
                'details' => $details,
                'category' => $category,
                'fund' => $fund,
                'channel' => $method === 'cash' ? 'cash' : 'bank',
                'in' => max(0, $amount),
                'out' => max(0, -$amount),
            ];
        };
        foreach ($this->within(StudentFeePayment::query()->with(['student:id,name', 'invoice:id,invoice_number']), 'paid_at', $from, $to, $branchId)->get() as $payment) {
            $add('fee', $payment->id, $payment->paid_at, $payment->receipt_number, trim($payment->student?->name.' · '.$payment->invoice?->invoice_number), Fund::GENERAL, $payment->method, $payment->amount);
        }
        // A reversal belongs to the branch and method of the payment it undoes.
        $reversals = StudentFeePaymentReversal::query()->with(['payment.student:id,name'])
            ->whereDate('reversed_on', '>=', $from)->whereDate('reversed_on', '<=', $to)
            ->when($branchId !== null, fn (Builder $query) => $query->whereHas('payment', fn (Builder $payment) => $payment->where('branch_id', $branchId)))
            ->get();
        foreach ($reversals as $reversal) {
            $add('reversal', $reversal->id, $reversal->reversed_on, $reversal->payment?->receipt_number, trim($reversal->payment?->student?->name.' · '.$reversal->reason), Fund::GENERAL, $reversal->payment?->method, -$reversal->amount);
        }
        foreach ($this->within(Donation::query()->live(), 'received_on', $from, $to, $branchId)->get() as $gift) {
            $add('donation', $gift->id, $gift->received_on, $gift->number, $gift->donor_name, (string) $kinds[$gift->fund_id], $gift->method, $gift->amount);
        }
        foreach ($this->within(Expense::query()->live(), 'spent_on', $from, $to, $branchId)->get() as $expense) {
            $add('expense', $expense->id, $expense->spent_on, $expense->number, $expense->description, (string) $kinds[$expense->getAttribute('fund_id')], $expense->method, -$expense->amount, $expense->category);
        }
        foreach ($this->within(SalarySlip::query()->paid()->with('person:id,name'), 'paid_on', $from, $to, $branchId)->get() as $slip) {
            $add('salary', $slip->id, $slip->paid_on, $slip->number, trim($slip->person?->name.' · '.$slip->month), (string) $kinds[$slip->getAttribute('fund_id')], $slip->method, -$slip->net);
        }
        foreach ($this->within(CashTransfer::query()->live(), 'moved_on', $from, $to, $branchId)->get() as $transfer) {
            $kind = (string) $kinds[$transfer->fund_id];
            $add('transfer', $transfer->id, $transfer->moved_on, null, $transfer->reference, $kind, $transfer->source, -$transfer->amount);
            $add('transfer', $transfer->id, $transfer->moved_on, null, $transfer->reference, $kind, $transfer->source === 'cash' ? 'bank' : 'cash', $transfer->amount);
        }

        usort($entries, fn (array $a, array $b): int => [$a['date'], $b['in'], $a['key']] <=> [$b['date'], $a['in'], $b['key']]);

        return $entries;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function within(Builder $query, string $column, string $from, string $to, ?int $branchId): Builder
    {
        return $query->whereDate($column, '>=', $from)->whereDate($column, '<=', $to)
            ->when($branchId !== null, fn (Builder $own) => $own->where($own->getModel()->qualifyColumn('branch_id'), $branchId));
    }
}
