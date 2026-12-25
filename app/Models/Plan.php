<?php

namespace App\Models;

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
 * @property string|null $monthly_price
 * @property bool $is_active
 */
class Plan extends Model
{
    protected $fillable = ['name', 'description', 'student_limit', 'monthly_price', 'is_active'];

    protected function casts(): array
    {
        return [
            'student_limit' => 'integer',
            'monthly_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }
}
