<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $hostel_id
 * @property string $name
 * @property int $beds
 */
class HostelRoom extends TenantOwnedModel
{
    protected $fillable = [
        'hostel_id', 'name', 'beds',
    ];

    protected function casts(): array
    {
        return [
            'hostel_id' => 'integer',
            'beds' => 'integer',
        ];
    }

    /** @return BelongsTo<Hostel, $this> */
    public function hostel(): BelongsTo
    {
        return $this->belongsTo(Hostel::class);
    }

    /** @return HasMany<HostelResidency, $this> */
    public function residencies(): HasMany
    {
        return $this->hasMany(HostelResidency::class, 'room_id');
    }
}
