<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone the madrasa pays each month.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $job_title
 * @property int $monthly_amount
 * @property bool $is_active
 */
class SalaryPerson extends TenantOwnedModel
{
    protected $table = 'salary_people';

    protected $fillable = ['branch_id', 'user_id', 'name', 'job_title', 'monthly_amount', 'is_active', 'created_by_name'];

    protected function casts(): array
    {
        return ['branch_id' => 'integer', 'user_id' => 'integer', 'monthly_amount' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<SalarySlip, $this> */
    public function slips(): HasMany
    {
        return $this->hasMany(SalarySlip::class, 'person_id');
    }
}
