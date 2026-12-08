<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HifzLog extends TenantOwnedModel
{
    protected $fillable = [
        'student_id', 'date', 'type', 'surah', 'ayat_from', 'ayat_to',
        'sabaq_para', 'sabaq_revision', 'from_ref', 'to_ref', 'rating',
        'memorization_quality', 'remarks', 'teacher_id', 'para', 'page_from', 'page_to',
        'line_from', 'line_to', 'total_lines', 'mistakes', 'prompts', 'grade',
        'grade_overridden', 'status', 'not_done_reason', 'para_completed', 'para_completed_at', 'branch_id', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'memorization_quality' => 'integer',
            'grade_overridden' => 'boolean',
            'para_completed' => 'boolean',
            'para_completed_at' => 'date',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
