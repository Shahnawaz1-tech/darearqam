<?php

namespace App\Services\Finance;

use App\Models\SalaryPerson;
use App\Models\SalarySlip;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Slips are made as drafts, adjusted, paid from a fund and, if wrong,
 * cancelled with a reason. A paid slip is never edited. Callers authorise.
 */
class SalaryBook
{
    public function __construct(
        private readonly FinanceNumbers $numbers,
        private readonly FinanceAudit $audit,
        private readonly FundBalances $balances,
    ) {}

    /**
     * A draft slip for everyone given who has none for the month.
     *
     * @param  Collection<int, SalaryPerson>  $people
     */
    public function make(string $month, Collection $people, User $by): int
    {
        try {
            return DB::transaction(function () use ($month, $people, $by): int {
                $have = SalarySlip::query()->where('active_key', "m:{$month}")->pluck('person_id')->flip();
                $new = $people->reject(fn (SalaryPerson $person): bool => $have->has($person->id))->values();
                $numbers = $new->isEmpty() ? [] : $this->numbers->take(FinanceNumbers::SALARY, $new->count());
                foreach ($new as $position => $person) {
                    $slip = SalarySlip::create([
                        'person_id' => $person->id,
                        'branch_id' => $person->branch_id,
                        'number' => $numbers[$position],
                        'month' => $month,
                        'basic' => $person->monthly_amount,
                        'net' => $person->monthly_amount,
                        'active_key' => "m:{$month}",
                        'created_by_name' => $by->name,
                    ]);
                    $this->audit->record('salary.made', $slip, $by, $slip->net);
                }

                return $new->count();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['month' => __('Slips were being made at the same moment. Check the list, then try again.')]);
        }
    }

    /** @param array{additions: int, additions_note: string|null, deductions: int, deductions_note: string|null} $data */
    public function adjust(SalarySlip $slip, array $data, User $by): void
    {
        DB::transaction(function () use ($slip, $data, $by): void {
            $slip = $this->lock($slip);
            $this->mustBeDraft($slip);
            $net = $slip->basic + $data['additions'] - $data['deductions'];
            if ($net < 0) {
                throw ValidationException::withMessages(['deductions' => __('The deductions are more than the salary.')]);
            }
            $slip->update([...$data, 'net' => $net]);
            $this->audit->record('salary.adjusted', $slip, $by, $net, ['additions' => $data['additions'], 'deductions' => $data['deductions']]);
        });
    }

    /**
     * Pays draft slips from one fund. Paid ones in the list are left alone, so
     * a form sent twice pays once.
     *
     * @param  list<int>  $slipIds
     * @param  array{paid_on: string, method: string, reference: string|null, fund: string}  $data
     */
    public function pay(array $slipIds, array $data, User $by): int
    {
        return DB::transaction(function () use ($slipIds, $data, $by): int {
            // The fund is locked first, then the slips, always in this order.
            $fund = $this->balances->payFrom($data['fund'], 0);
            $slips = SalarySlip::query()->whereKey($slipIds)->where('status', 'draft')->orderBy('id')->lockForUpdate()->get();
            $total = (int) $slips->sum('net');
            if ($total > 0) {
                $this->balances->payFrom($data['fund'], $total);
            }
            foreach ($slips as $slip) {
                $slip->forceFill([
                    'status' => 'paid',
                    'fund_id' => $fund->id,
                    'paid_on' => $data['paid_on'],
                    'method' => $data['method'],
                    'reference' => $data['reference'],
                    'paid_by_name' => $by->name,
                ])->save();
                $this->audit->record('salary.paid', $slip, $by, $slip->net);
            }

            return $slips->count();
        });
    }

    public function cancel(SalarySlip $slip, string $reason, User $by): void
    {
        DB::transaction(function () use ($slip, $reason, $by): void {
            $slip = $this->lock($slip);
            if ($slip->status === 'cancelled') {
                return;
            }
            $before = $slip->status;
            $slip->forceFill([
                'status' => 'cancelled',
                'active_key' => null,
                'cancelled_at' => now(),
                'cancelled_by_name' => $by->name,
                'cancel_reason' => $reason,
            ])->save();
            $this->audit->record('salary.cancelled', $slip, $by, $slip->net, ['reason' => $reason, 'was' => $before]);
        });
    }

    private function lock(SalarySlip $slip): SalarySlip
    {
        return SalarySlip::query()->whereKey($slip->id)->lockForUpdate()->firstOrFail();
    }

    private function mustBeDraft(SalarySlip $slip): void
    {
        if ($slip->status !== 'draft') {
            throw ValidationException::withMessages(['message' => __('A paid or cancelled slip cannot be changed.')]);
        }
    }
}
