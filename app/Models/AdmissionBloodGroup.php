<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionBloodGroup extends AdmissionCatalog
{
    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'blood_group_id');
    }
}
