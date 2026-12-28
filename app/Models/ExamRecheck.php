<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A teacher's request to correct one locked mark. It changes nothing until the
 * office approves it, and then it opens that one mark for one correction.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $exam_id
 * @property int $subject_id
 * @property int $student_id
 * @property string $status
 * @property int|null $is_open 1 while it waits or may be used. Null afterwards.
 * @property string $reason
 * @property int|null $original_marks
 * @property bool $original_absent
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property int|null $corrected_marks
 * @property bool $corrected_absent
 * @property int|null $corrected_by
 * @property Carbon|null $corrected_at
 * @property Carbon|null $created_at
 * @property-read Exam|null $exam
 * @property-read Subject|null $subject
 * @property-read Student|null $student
 * @property-read User|null $requester
 * @property-read User|null $decider
 * @property-read User|null $corrector
 */
class ExamRecheck extends TenantOwnedModel
{
    /** Approved: the mark is open for one correction. Corrected: that correction is in, and the mark is locked again. */
    public const STATUSES = ['pending', 'approved', 'corrected', 'rejected', 'withdrawn'];

    protected $fillable = [
        'exam_id', 'subject_id', 'student_id', 'status', 'is_open', 'reason', 'original_marks', 'original_absent',
        'requested_by', 'decided_by', 'decided_at', 'decision_note', 'corrected_marks', 'corrected_absent', 'corrected_by', 'corrected_at',
    ];

    protected $attributes = ['status' => 'pending', 'is_open' => 1];

    protected function casts(): array
    {
        return [
            'exam_id' => 'integer', 'subject_id' => 'integer', 'student_id' => 'integer', 'is_open' => 'integer',
            'original_marks' => 'integer', 'original_absent' => 'boolean', 'corrected_marks' => 'integer', 'corrected_absent' => 'boolean',
            'requested_by' => 'integer', 'decided_by' => 'integer', 'decided_at' => 'datetime', 'corrected_by' => 'integer', 'corrected_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> What every page shows about it. */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'reason' => $this->reason,
            'original' => ['marks' => $this->original_marks, 'absent' => $this->original_absent],
            'corrected' => $this->corrected_at === null ? null : ['marks' => $this->corrected_marks, 'absent' => $this->corrected_absent],
            'requestedBy' => $this->requester?->name,
            'requestedAt' => $this->created_at?->toIso8601String(),
            'decidedBy' => $this->decider?->name,
            'decidedAt' => $this->decided_at?->toIso8601String(),
            'note' => $this->decision_note,
            'correctedBy' => $this->corrector?->name,
            'correctedAt' => $this->corrected_at?->toIso8601String(),
        ];
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<User, $this> */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
