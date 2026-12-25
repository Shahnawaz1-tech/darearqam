<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What was taught in one lesson. It is corrected or cancelled, never deleted.
 *
 * @property int $id
 * @property int $assignment_id
 * @property int|null $section_id
 * @property int $version_id
 * @property int $item_id
 * @property string $lineage
 * @property int|null $teacher_id
 * @property int|null $recorded_by
 * @property CarbonImmutable $taught_on
 * @property string $kind A SyllabusCatalog::KINDS key.
 * @property bool $counts
 * @property float $from_quantity How much of the topic was done before this lesson.
 * @property float $to_quantity
 * @property float $quantity
 * @property int|null $periods
 * @property int|null $minutes
 * @property string|null $reference
 * @property string|null $quality
 * @property string|null $remarks
 * @property string|null $request_key
 * @property string|null $live_key
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property CarbonImmutable|null $created_at
 * @property-read SyllabusAssignment $assignment
 * @property-read StudentSection|null $section
 * @property-read SyllabusItem $item
 * @property-read User|null $teacher
 */
class TeachingEntry extends TenantOwnedModel
{
    protected $fillable = [
        'assignment_id', 'section_id', 'version_id', 'item_id', 'lineage', 'teacher_id', 'recorded_by', 'taught_on', 'kind',
        'counts', 'from_quantity', 'to_quantity', 'quantity', 'periods', 'minutes', 'reference', 'quality', 'remarks',
        'request_key', 'live_key', 'voided_at', 'voided_by', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'taught_on' => 'date', 'counts' => 'boolean', 'from_quantity' => 'float', 'to_quantity' => 'float',
            'quantity' => 'float', 'periods' => 'integer', 'minutes' => 'integer', 'voided_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<TeachingEntry>  $query
     * @return Builder<TeachingEntry>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('teaching_entries.voided_at');
    }

    /** @return BelongsTo<SyllabusAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(SyllabusAssignment::class, 'assignment_id');
    }

    /** @return BelongsTo<StudentSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'section_id');
    }

    /** @return BelongsTo<SyllabusItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(SyllabusItem::class, 'item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
