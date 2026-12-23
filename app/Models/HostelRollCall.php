<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where one resident was on one night.
 *
 * @property int $id
 * @property int $hostel_id
 * @property int $student_id
 * @property string $night
 * @property string $status
 * @property string|null $note
 * @property string|null $recorded_by_name
 */
class HostelRollCall extends TenantOwnedModel
{
    public const STATUSES = ['present', 'away', 'missing'];

    protected $fillable = [
        'hostel_id', 'student_id', 'night', 'status', 'note', 'recorded_by_name',
    ];

    protected function casts(): array
    {
        return [
            'hostel_id' => 'integer',
            'student_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Student, $this> Archived students stay visible, so their bed can be freed. */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /** @return HasMany<HostelRollCallChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(HostelRollCallChange::class, 'roll_call_id');
    }
}
