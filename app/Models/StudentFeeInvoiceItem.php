<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;

/**
 * One fee on a challan.
 *
 * @property string $name
 * @property int $amount
 * @property string|null $charge_key
 */
class StudentFeeInvoiceItem extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    protected $fillable = ['invoice_id', 'student_id', 'fee_structure_id', 'name', 'amount', 'charge_key', 'is_demo'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'is_demo' => 'boolean'];
    }
}
