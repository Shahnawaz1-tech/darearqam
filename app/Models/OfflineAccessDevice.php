<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
