<?php

namespace App\Services\Finance;

use App\Models\Donation;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\SalarySlip;
use App\Models\StudentFeePayment;
use App\Models\StudentFeePaymentReversal;
use Illuminate\Validation\ValidationException;

/** What is in each fund, over the whole madrasa. */
class FundBalances
{
    public function of(Fund $fund): int
    {
        $balance = $fund->opening_cash + $fund->opening_bank
            + (int) Donation::query()->live()->where('fund_id', $fund->id)->sum('amount');
        // Student fees are the madrasa's ordinary income.
        if ($fund->kind === Fund::GENERAL) {
            $balance += (int) StudentFeePayment::query()->sum('amount') - (int) StudentFeePaymentReversal::query()->sum('amount');
        }

        return $balance
            - (int) Expense::query()->live()->where('fund_id', $fund->id)->sum('amount')
            - (int) SalarySlip::query()->paid()->where('fund_id', $fund->id)->sum('net');
    }

    /**
     * The fund to pay from, refused when it is locked or does not hold enough.
     * Call inside a transaction: the row stays locked until it commits.
     * The general fund may go below zero, as its opening balance may not have
     * been entered yet. The others never do.
     */
    public function payFrom(string $kind, int $amount): Fund
    {
        if (in_array($kind, Fund::LOCKED, true)) {
            throw ValidationException::withMessages(['fund' => __('Spending from this fund is closed until the mufti\'s guidance has been added.')]);
        }
        Fund::forKind($kind);
        $fund = Fund::query()->where('kind', $kind)->lockForUpdate()->firstOrFail();
        if ($kind !== Fund::GENERAL && $amount > $this->of($fund)) {
            throw ValidationException::withMessages(['amount' => __('This fund does not hold that much.')]);
        }

        return $fund;
    }
}
