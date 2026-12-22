<?php

namespace App\Models;

class ExamSubject extends TenantOwnedModel
{
    protected $fillable = ['exam_id', 'subject_id', 'subject', 'date', 'time', 'hall', 'total_marks', 'passing_marks'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total_marks' => 'integer', 'passing_marks' => 'integer', 'subject_id' => 'integer'];
    }
}
