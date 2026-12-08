<?php

namespace App\Models;

class HifzLog extends TenantOwnedModel
{
    protected $fillable = [
        'student_id', 'date', 'type', 'surah', 'ayat_from', 'ayat_to',
        'sabaq_para', 'sabaq_revision', 'from_ref', 'to_ref', 'rating',
        'memorization_quality', 'remarks', 'teacher_id', 'para', 'page_from', 'page_to',
        'line_from', 'line_to', 'total_lines', 'mistakes', 'prompts', 'grade',
        'grade_overridden', 'status', 'not_done_reason', 'branch_id', 'recorded_by',
    ];
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'memorization_quality' => 'integer',
            'grade_overridden' => 'boolean',
        ];
    }
}
