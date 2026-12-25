<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The register of a class, or of one section, handed in for a session.
 *
 * @property int $id
 * @property int $class_id
 * @property int $section_key The section, or 0 for the whole class.
 * @property Carbon $date
 * @property string $session
 * @property int $students
 * @property int $marked
 * @property bool $is_late Handed in after the time the madrasa set.
 * @property int|null $submitted_by
 * @property Carbon $submitted_at
 * @property-read User|null $submitter
 */
class AttendanceSubmission extends TenantOwnedModel
{
    protected $fillable = ['class_id', 'section_key', 'date', 'session', 'students', 'marked', 'is_late', 'submitted_by', 'submitted_at'];

    protected function casts(): array
    {
        return ['date' => 'date', 'section_key' => 'integer', 'students' => 'integer', 'marked' => 'integer', 'is_late' => 'boolean', 'submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
