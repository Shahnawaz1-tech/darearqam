<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property list<int>|null $class_ids
 * @property Carbon|null $expires_at
 * @property Carbon|null $last_sync_at
 * @property Carbon|null $revoked_at
 */
class OfflineAccessDevice extends Model
{
    protected $fillable = [
        'tenant_id', 'user_id', 'device_uuid', 'secret_hash', 'class_ids',
        'expires_at', 'last_sync_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'class_ids' => 'array',
            'expires_at' => 'datetime',
            'last_sync_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
