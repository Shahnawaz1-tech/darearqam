<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $student_id
 * @property int|null $class_id
 * @property int|null $section_id
 * @property int|null $branch_id
 * @property string $academic_year
 * @property int|null $academic_session_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property string $status See STATUSES.
 * @property-read Student|null $student
 * @property-read MadrasaClass|null $class
 * @property-read StudentSection|null $section
 * @property-read AcademicSession|null $academicSession
 */
class StudentEnrollment extends TenantOwnedModel
{
    public const STATUSES = ['active', 'promoted', 'repeated', 'completed', 'transferred', 'withdrawn'];

    protected $fillable = [
        'student_id', 'class_id', 'section_id', 'branch_id',
        'academic_year', 'academic_session_id', 'started_at', 'ended_at', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'date',
            'ended_at' => 'date',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<StudentSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'section_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /**
     * @param  Builder<StudentEnrollment>  $query
     * @return Builder<StudentEnrollment>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
