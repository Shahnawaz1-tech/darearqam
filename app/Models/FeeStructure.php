<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A fee that challans are made from.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property int|null $class_id
 * @property string $name
 * @property string $frequency
 * @property int $amount
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property bool $new_students_only
 * @property bool $hostel_only Charged to students living in a hostel that month.
 * @property bool $is_active
 */
class FeeStructure extends TenantOwnedModel
{
    public const FREQUENCIES = ['monthly', 'yearly', 'once'];

    protected $fillable = [
        'branch_id', 'class_id', 'name', 'frequency', 'amount', 'starts_on', 'ends_on',
        'new_students_only', 'hostel_only', 'is_active', 'created_by', 'created_by_name',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'branch_id' => 'integer',
            'class_id' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'new_students_only' => 'boolean',
            'hostel_only' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<StudentFeeInvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StudentFeeInvoiceItem::class);
    }
}
