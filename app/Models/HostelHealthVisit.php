<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostelHealthVisit extends TenantOwnedModel
{
    public const CATEGORIES = ['routine', 'illness', 'injury', 'other'];

    protected $fillable = [
        'hostel_id', 'student_id', 'visited_on', 'category', 'follow_up_on', 'completed_on',
        'recorded_by_name', 'completed_by_name',
    ];

    protected function casts(): array
    {
        return ['visited_on' => 'date', 'follow_up_on' => 'date', 'completed_on' => 'date'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
