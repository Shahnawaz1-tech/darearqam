<?php

namespace App\Services\Finance;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Running numbers for bills, receipts, vouchers and library books, one series
 * per madrasa.
 * Call inside the transaction that saves the record, so no number is lost or
 * given twice.
 */
class FinanceNumbers
{
    public const CHALLAN = 'CH';

    public const RECEIPT = 'R';

    public const EXPENSE = 'V';

    public const DONATION = 'D';

    public const SALARY = 'S';

    public const LIBRARY_COPY = 'K';

    public function __construct(private readonly TenantContext $context) {}

    public function next(string $kind): string
    {
        return $this->take($kind)[0];
    }

    /** @return list<string> */
    public function take(string $kind, int $count = 1): array
    {
        $tenantId = $this->context->current()?->getKey() ?? throw new LogicException('A madrasa must be open to number its records.');
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Numbers are given inside the transaction that saves the record.');
        }

        $row = ['tenant_id' => $tenantId, 'kind' => $kind];
        DB::table('finance_sequences')->insertOrIgnore([...$row, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $last = (int) DB::table('finance_sequences')->where($row)->lockForUpdate()->value('last_number');
        DB::table('finance_sequences')->where($row)->update(['last_number' => $last + $count, 'updated_at' => now()]);

        return array_map(
            fn (int $number): string => $kind.'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT),
            range($last + 1, $last + $count),
        );
    }
}
