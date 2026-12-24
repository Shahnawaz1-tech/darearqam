<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step in a student's way through the madrasa. Rows are only added, so the
 * history stays true when an enrollment is reopened or a section changes.
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $branch_id
 * @property int|null $enrollment_id
 * @property string|null $batch_id
 * @property string $kind See KINDS.
 * @property int|null $from_session_id
 * @property int|null $to_session_id
 * @property int|null $from_class_id
 * @property int|null $to_class_id
 * @property int|null $from_section_id
 * @property int|null $to_section_id
 * @property CarbonImmutable $effective_on
 * @property string|null $reason
 * @property int|null $created_by
 * @property-read Student|null $student
 * @property-read AcademicSession|null $fromSession
 * @property-read AcademicSession|null $toSession
 * @property-read MadrasaClass|null $fromClass
 * @property-read MadrasaClass|null $toClass
 * @property-read StudentSection|null $fromSection
 * @property-read StudentSection|null $toSection
 * @property-read User|null $creator
 */
class StudentPlacement extends TenantOwnedModel
{
    public const KINDS = ['enrolled', 'promoted', 'repeated', 'completed', 'class_transfer', 'section_transfer', 're_admitted', 'withdrawn'];

    protected $fillable = [
        'student_id', 'branch_id', 'enrollment_id', 'batch_id', 'kind',
        'from_session_id', 'to_session_id', 'from_class_id', 'to_class_id', 'from_section_id', 'to_section_id',
        'effective_on', 'reason', 'created_by',
    ];

    protected function casts(): array
    {
        return ['effective_on' => 'date'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function fromSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'from_session_id');
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function toSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'to_session_id');
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function fromClass(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'from_class_id');
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function toClass(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'to_class_id');
    }

    /** @return BelongsTo<StudentSection, $this> */
    public function fromSection(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'from_section_id');
    }

    /** @return BelongsTo<StudentSection, $this> */
    public function toSection(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'to_section_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
