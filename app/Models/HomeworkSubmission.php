<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeworkSubmission extends TenantOwnedModel
{
    protected $fillable = ['homework_id', 'student_id', 'status', 'submitted_at', 'file_path', 'original_filename', 'text', 'marks', 'feedback'];

    protected function casts(): array { return ['submitted_at' => 'datetime', 'marks' => 'integer']; }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function homework(): BelongsTo
    {
        return $this->belongsTo(Homework::class);
    }
}
