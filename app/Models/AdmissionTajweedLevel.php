<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionTajweedLevel extends AdmissionCatalog
{
    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'tajweed_level_id');
    }
}
