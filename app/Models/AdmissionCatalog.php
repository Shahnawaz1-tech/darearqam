<?php

namespace App\Models;

use App\Services\AdmissionCatalogDefaults;

/**
 * @property int $id
 * @property string $name
 * @property string|null $name_ur
 * @property string|null $name_ar
 * @property string $code
 * @property bool $is_required
 * @property list<string>|null $allowed_mimes
 * @property int|null $max_size_kb
 */
abstract class AdmissionCatalog extends TenantOwnedModel
{
    protected $fillable = [
        'name',
        'name_ur',
        'name_ar',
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

    /** The name in the reader's language, as far as it is known. */
    public function localName(): string
    {
        $urdu = $this->name_ur ?: (AdmissionCatalogDefaults::URDU[$this->code] ?? null);

        return match (app()->getLocale()) {
            'en' => $this->name,
            // An Arabic reader knows the Urdu letters better than the English ones.
            'ar' => $this->name_ar ?: (AdmissionCatalogDefaults::ARABIC[$this->code] ?? $urdu ?? $this->name),
            default => $urdu ?? $this->name,
        };
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_required' => 'boolean',
            'allowed_mimes' => 'array',
        ];
    }
}
