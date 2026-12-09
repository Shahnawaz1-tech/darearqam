<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionDocumentType extends AdmissionCatalog
{
    public function documents(): HasMany
    {
        return $this->hasMany(AdmissionDocument::class, 'document_type_id');
    }
}
