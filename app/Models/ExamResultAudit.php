<?php

namespace App\Models;

class ExamResultAudit extends TenantOwnedModel
{
    protected $fillable = [
        'exam_id', 'student_id', 'subject_id', 'action', 'old_value', 'new_value', 'reason', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'old_value' => 'array',
            'new_value' => 'array',
        ];
    }
}
