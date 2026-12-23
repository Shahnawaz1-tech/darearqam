<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $admission_application_id
 * @property string $path
 * @property string $original_filename
 * @property string $mime_type
 * @property int $size_bytes
 */
class AdmissionDocument extends TenantOwnedModel
{
    protected $fillable = [
        'admission_application_id',
        'document_type_id',
        'uploaded_by_id',
        'disk',
        'path',
        'original_filename',
        'mime_type',
        'size_bytes',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }

    /** @return BelongsTo<AdmissionDocumentType, $this> */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(AdmissionDocumentType::class, 'document_type_id');
    }
}
