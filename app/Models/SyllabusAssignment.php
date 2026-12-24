<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A class (or one section) that follows a syllabus for a subject.
 *
 * @property int $id
 * @property int $syllabus_id
 * @property int|null $version_id
 * @property int $academic_session_id
 * @property int $class_id
 * @property int|null $section_id
 * @property int $subject_id
 * @property bool $by_section
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $target_on
 * @property string $status active or ended.
 * @property CarbonImmutable|null $ended_on
 * @property string|null $live_key
 * @property-read Syllabus $syllabus
 * @property-read SyllabusVersion|null $version
 * @property-read AcademicSession $session
 * @property-read MadrasaClass $class
 * @property-read StudentSection|null $section
 * @property-read Subject $subject
 */
class SyllabusAssignment extends TenantOwnedModel
{
    protected $fillable = [
        'syllabus_id', 'version_id', 'academic_session_id', 'class_id', 'section_id', 'subject_id', 'by_section',
        'starts_on', 'target_on', 'status', 'ended_on', 'assigned_by', 'live_key',
    ];

    protected function casts(): array
    {
        return ['by_section' => 'boolean', 'starts_on' => 'date', 'target_on' => 'date', 'ended_on' => 'date'];
    }

    /** What may exist only once while it is open. */
    public static function liveKey(int $sessionId, int $classId, ?int $sectionId, int $subjectId): string
    {
        return implode(':', [$sessionId, $classId, $sectionId ?? 0, $subjectId]);
    }

    /** @return BelongsTo<Syllabus, $this> */
    public function syllabus(): BelongsTo
    {
        return $this->belongsTo(Syllabus::class);
    }

    /** @return BelongsTo<SyllabusVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SyllabusVersion::class, 'version_id');
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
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

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return HasMany<TeachingEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(TeachingEntry::class, 'assignment_id');
    }
}
