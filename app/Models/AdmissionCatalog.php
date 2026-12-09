<?php

namespace App\Models;

abstract class AdmissionCatalog extends TenantOwnedModel
{
    protected $fillable = [
        'name',
        'name_ur',
        'code',
        'description',
        'is_active',
        'sort_order',
        'province_id',
        'district_id',
        'allowed_mimes',
        'max_size_kb',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_required' => 'boolean',
            'allowed_mimes' => 'array',
        ];
    }
}
