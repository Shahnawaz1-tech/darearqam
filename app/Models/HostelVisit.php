<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostelVisit extends TenantOwnedModel
{
    protected $fillable = [
        'hostel_id', 'student_id', 'visitor_name', 'relationship', 'arrived_at',
        'departed_at', 'recorded_by_name', 'departure_by_name',
    ];

    protected function casts(): array
    {
        return ['arrived_at' => 'datetime', 'departed_at' => 'datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
