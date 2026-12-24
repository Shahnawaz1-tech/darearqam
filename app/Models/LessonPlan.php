<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A lesson meant for a day. It counts as taught only when an entry says so.
 *
 * @property int $id
 * @property int $assignment_id
 * @property int|null $section_id
 * @property int $item_id
 * @property string $lineage
 * @property int|null $teacher_id
 * @property CarbonImmutable $planned_on
 * @property CarbonImmutable|null $first_planned_on
 * @property float|null $quantity
 * @property int|null $periods
 * @property string|null $note
 * @property string $status See STATUSES.
 * @property int|null $entry_id
 * @property string|null $missed_reason
 * @property string|null $missed_note
 * @property string|null $live_key
 * @property-read SyllabusAssignment $assignment
 * @property-read StudentSection|null $section
 * @property-read SyllabusItem $item
 * @property-read User|null $teacher
 */
class LessonPlan extends TenantOwnedModel
{
    public const STATUSES = ['planned', 'taught', 'missed'];

    public const REASONS = ['holiday', 'teacher_absent', 'class_absent', 'exam', 'event', 'other'];

    protected $fillable = [
        'assignment_id', 'section_id', 'item_id', 'lineage', 'teacher_id', 'planned_on', 'first_planned_on', 'quantity',
        'periods', 'note', 'status', 'entry_id', 'missed_reason', 'missed_note', 'created_by', 'live_key',
    ];

    protected function casts(): array
    {
        return ['planned_on' => 'date', 'first_planned_on' => 'date', 'quantity' => 'float', 'periods' => 'integer'];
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
