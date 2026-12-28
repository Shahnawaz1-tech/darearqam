<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceQrCredential extends Model
{
    protected $fillable = [
        'tenant_id', 'subject_type', 'subject_id', 'token_hash', 'token_encrypted',
        'is_active', 'issued_at', 'last_used_at', 'expires_on', 'blocked_at', 'barcode',
    ];

    protected $casts = [
        'token_encrypted' => 'encrypted',
        'is_active' => 'boolean',
        'issued_at' => 'datetime',
        'last_used_at' => 'datetime',
        'expires_on' => 'immutable_date',
        'blocked_at' => 'datetime',
    ];
}
