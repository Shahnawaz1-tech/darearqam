<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A boarding house for boys or for girls.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string $name
 * @property string $gender
 * @property int|null $warden_id
 * @property bool $is_active
 */
class Hostel extends TenantOwnedModel
{
    public const GENDERS = ['male', 'female'];

    protected $fillable = [
        'branch_id', 'name', 'gender', 'warden_id', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'warden_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function warden(): BelongsTo
    {
        return $this->belongsTo(User::class, 'warden_id');
    }

    /** @return HasMany<HostelRoom, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(HostelRoom::class, 'hostel_id');
    }

    /** @return HasMany<HostelResidency, $this> */
    public function residencies(): HasMany
    {
        return $this->hasMany(HostelResidency::class, 'hostel_id');
    }
}
