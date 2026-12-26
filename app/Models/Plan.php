<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the platform offers madrasas. Prices are for information; no money is
 * collected by the system. What was paid is written down in PlanPayment.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int|null $student_limit
 * @property int|null $staff_limit
 * @property int|null $branch_limit
 * @property int|null $storage_limit In MB.
 * @property string|null $monthly_price
 * @property string|null $yearly_price
 * @property bool $is_active
 */
class Plan extends Model
{
    use OnPlatform;

    protected $fillable = ['name', 'description', ...self::TERMS, 'is_active'];

    /** What a madrasa gets, and for how much. */
    public const TERMS = ['student_limit', 'staff_limit', 'branch_limit', 'storage_limit', 'monthly_price', 'yearly_price'];

    protected function casts(): array
    {
        return [
            'student_limit' => 'integer',
            'staff_limit' => 'integer',
            'branch_limit' => 'integer',
            'storage_limit' => 'integer',
            'monthly_price' => 'decimal:2',
            'yearly_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** The usual price for one month or one year. */
    public function price(string $billing): ?string
    {
        return $billing === Subscription::YEARLY ? $this->yearly_price : $this->monthly_price;
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }
}
