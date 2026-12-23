<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $homework_id
 * @property int $student_id
 * @property string $status pending|submitted|late|graded
 * @property Carbon|null $submitted_at null when the work was done on paper
 * @property string|null $file_path
 * @property string|null $original_filename
 * @property string|null $text
 * @property int|null $marks
 * @property string|null $feedback
 */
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
