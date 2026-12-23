<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stay in one room. A move ends it and starts another.
 *
 * Days are plain Y-m-d text.
 *
 * @property int $id
 * @property int $hostel_id
 * @property int $room_id
 * @property int $student_id
 * @property string $joined_on
 * @property string|null $left_on
 * @property string|null $left_reason
 * @property int|null $current_key
 */
class HostelResidency extends TenantOwnedModel
{
    protected $fillable = [
        'hostel_id', 'room_id', 'student_id', 'joined_on', 'left_on', 'left_reason', 'current_key', 'recorded_by_name', 'ended_by_name',
    ];

    protected function casts(): array
    {
        return [
            'hostel_id' => 'integer',
            'room_id' => 'integer',
            'student_id' => 'integer',
        ];
    }

    /**
     * Students living there now.
     *
     * @param  Builder<HostelResidency>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('left_on');
    }

    /** @return BelongsTo<Hostel, $this> */
    public function hostel(): BelongsTo
    {
        return $this->belongsTo(Hostel::class);
    }

    /** @return BelongsTo<HostelRoom, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(HostelRoom::class, 'room_id');
    }

    /** @return BelongsTo<Student, $this> Archived students stay visible, so their bed can be freed. */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
