<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $code
 * @property string $type
 * @property string $session
 * @property string|null $description
 * @property int|null $capacity
 * @property int|null $academic_session_id
 * @property int|null $branch_id
 * @property int|null $department_id
 * @property int|null $class_teacher_id
 * @property int $sort_order
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property-read AcademicSession|null $academicSession
 * @property-read AdmissionDepartment|null $department
 * @property-read Branch|null $branch
 * @property-read User|null $classTeacher
 */
class MadrasaClass extends Model
{
    use BelongsToTenant;

    protected $table = 'classes';

    protected $fillable = [
        'name', 'code', 'description', 'capacity', 'type', 'session',
        'academic_session_id', 'branch_id', 'department_id', 'class_teacher_id', 'sort_order', 'is_active', 'is_demo',
    ];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer', 'archived_at' => 'datetime'];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        // A class in use is never in the archive.
        static::saving(function (MadrasaClass $class): void {
            if ($class->is_active) {
                $class->archived_at = null;
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<Student, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'class_id');
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'class_id');
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /** @return BelongsTo<AdmissionDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(AdmissionDepartment::class, 'department_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function classTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'class_teacher_id');
    }

    /** @return BelongsToMany<AcademicSession, $this> */
    public function academicSessions(): BelongsToMany
    {
        return $this->belongsToMany(AcademicSession::class, 'class_academic_session', 'class_id', 'academic_session_id')
            ->withTimestamps();
    }

    /** @return BelongsToMany<Subject, $this> */
    public function assignedSubjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'class_subject', 'class_id', 'subject_id')
            ->withPivot(['tenant_id'])
            ->withTimestamps();
    }

    /** @return HasMany<Subject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'class_id');
    }

    /** @return HasMany<Exam, $this> */
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'class_id');
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'class_id');
    }

    /** @return HasMany<StudentSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(StudentSection::class, 'class_id');
    }

    /** With students, enrollments, exams, attendance or applications it stays in its session. */
    public function hasHistory(): bool
    {
        return $this->students()->exists()
            || $this->enrollments()->exists()
            || $this->exams()->exists()
            || $this->attendances()->exists()
            || AdmissionApplication::query()->where('class_id', $this->id)->exists();
    }

    /**
     * @param  Builder<MadrasaClass>  $query
     * @return Builder<MadrasaClass>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
