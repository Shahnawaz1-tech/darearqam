<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostelGatePass extends TenantOwnedModel
{
    protected $fillable = [
        'hostel_id', 'student_id', 'issued_at', 'expected_on', 'reason', 'returned_at',
        'issued_by_name', 'returned_by_name', 'open_student_id',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'returned_at' => 'datetime', 'expected_on' => 'date'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
