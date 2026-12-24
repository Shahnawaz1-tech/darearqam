<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A unit, topic or subtopic. One with topics under it is a heading: only the
 * lowest level is taught and counted.
 *
 * @property int $id
 * @property int $version_id
 * @property int|null $parent_id
 * @property string $lineage The same in every version of the syllabus.
 * @property string $title
 * @property string|null $description
 * @property string|null $objectives
 * @property int $position
 * @property string $measure A SyllabusCatalog::MEASURES key.
 * @property string|null $unit_label
 * @property float $quantity
 * @property int $first_unit
 * @property CarbonImmutable|null $planned_from
 * @property CarbonImmutable|null $planned_to
 * @property int|null $periods
 * @property int|null $prerequisite_id
 * @property bool $is_active
 * @property-read SyllabusVersion $version
 * @property-read SyllabusItem|null $parent
 */
class SyllabusItem extends TenantOwnedModel
{
    protected $fillable = [
        'version_id', 'parent_id', 'lineage', 'title', 'description', 'objectives', 'position', 'measure', 'unit_label',
        'quantity', 'first_unit', 'planned_from', 'planned_to', 'periods', 'prerequisite_id', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer', 'quantity' => 'float', 'first_unit' => 'integer', 'periods' => 'integer',
            'planned_from' => 'date', 'planned_to' => 'date', 'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<SyllabusVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SyllabusVersion::class, 'version_id');
    }

    /** @return BelongsTo<SyllabusItem, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(SyllabusItem::class, 'parent_id');
    }
}
