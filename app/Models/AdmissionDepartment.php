<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionDepartment extends AdmissionCatalog
{
    /** @return HasMany<MadrasaClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(MadrasaClass::class, 'department_id');
    }

    /** @return HasMany<AdmissionApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'department_id');
    }
}
