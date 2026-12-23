<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person's pay for one month.
 *
 * @property int $id
 * @property int $person_id
 * @property int|null $branch_id
 * @property string $number
 * @property string $month
 * @property int $basic
 * @property int $additions
 * @property string|null $additions_note
 * @property int $deductions
 * @property string|null $deductions_note
 * @property int $net
 * @property string $status
 * @property Carbon|null $paid_on
 * @property string|null $method
 * @property string|null $reference
 * @property string|null $paid_by_name
 * @property string|null $cancel_reason
 * @property string|null $cancelled_by_name
 * @property-read SalaryPerson|null $person
 */
class SalarySlip extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    protected $fillable = [
        'person_id', 'branch_id', 'number', 'month', 'basic', 'additions', 'additions_note', 'deductions',
        'deductions_note', 'net', 'status', 'active_key', 'created_by_name',
    ];

    protected $attributes = ['status' => 'draft', 'additions' => 0, 'deductions' => 0];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer', 'basic' => 'integer', 'additions' => 'integer', 'deductions' => 'integer',
            'net' => 'integer', 'paid_on' => 'date', 'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SalaryPerson, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(SalaryPerson::class, 'person_id');
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** @param Builder<self> $query Money that has left the madrasa and counts. */
    public function scopePaid(Builder $query): void
    {
        $query->where('salary_slips.status', 'paid');
    }
}
