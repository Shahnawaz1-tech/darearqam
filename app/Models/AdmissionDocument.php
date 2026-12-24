<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $admission_application_id
 * @property string $path
 * @property string $original_filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $document_type_id
 * @property string|null $field_key The custom question that asked for this file.
 * @property string $status See STATUSES.
 * @property string|null $remarks
 * @property Carbon|null $checked_at
 * @property Carbon|null $superseded_at
 * @property Carbon|null $created_at
 */
class AdmissionDocument extends TenantOwnedModel
{
    /** A type without a file is "not submitted"; that is worked out, not stored. */
    public const STATUSES = ['submitted', 'under_verification', 'verified', 'rejected', 'replacement_requested'];

    /** The family has to send this again. */
    public const REFUSED = ['rejected', 'replacement_requested'];

    protected $fillable = [
        'admission_application_id',
        'document_type_id',
        'uploaded_by_id',
        'disk',
        'path',
        'original_filename',
        'mime_type',
        'size_bytes',
        'status',
        'checked_by_id',
        'checked_at',
        'remarks',
        'superseded_at',
        'field_key',
    ];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'superseded_at' => 'datetime'];
    }

    /** @param Builder<self> $query Not replaced by a newer file. */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('superseded_at');
    }

    /** @return BelongsTo<User, $this> */
    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_id');
    }

    /** @return BelongsTo<AdmissionApplication, $this> */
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
