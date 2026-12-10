<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionDistrict extends AdmissionCatalog
{
    public function province(): BelongsTo
    {
        return $this->belongsTo(AdmissionProvince::class);
    }

    public function cities(): HasMany
    {
        return $this->hasMany(AdmissionCity::class, 'district_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'district_id');
    }
}
