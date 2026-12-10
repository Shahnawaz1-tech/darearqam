<?php

namespace App\Models;

class CertificateTemplate extends TenantOwnedModel
{
    protected $fillable = [
        'name', 'type', 'content', 'locale', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
