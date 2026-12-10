<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionCity extends AdmissionCatalog
{
    public function district(): BelongsTo
    {
        return $this->belongsTo(AdmissionDistrict::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'city_id');
    }
}
