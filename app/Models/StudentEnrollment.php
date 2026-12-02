<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentEnrollment extends TenantOwnedModel
{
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

    public function section(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'section_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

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
