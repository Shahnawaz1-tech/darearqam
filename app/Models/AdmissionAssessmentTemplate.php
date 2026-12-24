<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $name
 * @property string|null $name_ur
 * @property string|null $name_ar
 * @property string $category
 * @property int|null $department_id
 * @property int $total_marks
 * @property int $passing_marks
 * @property list<array{name: string, marks: int}>|null $criteria
 * @property string|null $instructions
 * @property bool $is_active
 */
class AdmissionAssessmentTemplate extends TenantOwnedModel
{
    public const CATEGORIES = ['quran_reading', 'hifz', 'nazra', 'urdu', 'arabic', 'general', 'custom'];

    protected $fillable = [
        'name', 'name_ur', 'name_ar', 'category', 'department_id', 'total_marks', 'passing_marks', 'criteria', 'instructions', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['criteria' => 'array', 'is_active' => 'boolean', 'total_marks' => 'integer', 'passing_marks' => 'integer', 'sort_order' => 'integer'];
    }

    /** @return BelongsTo<AdmissionDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(AdmissionDepartment::class, 'department_id');
    }

    public function localName(): string
    {
        return match (app()->getLocale()) {
            'en' => $this->name,
            'ar' => $this->name_ar ?: ($this->name_ur ?: $this->name),
            default => $this->name_ur ?: $this->name,
        };
    }
}
