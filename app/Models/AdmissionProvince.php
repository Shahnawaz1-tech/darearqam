<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionProvince extends AdmissionCatalog
{
    public function districts(): HasMany
    {
        return $this->hasMany(AdmissionDistrict::class, 'province_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'province_id');
    }
}
