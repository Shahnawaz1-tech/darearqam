<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a subject covers in a session. The outline is in its versions; the
 * classes that follow it are in its assignments.
 *
 * @property int $id
 * @property int|null $branch_id Without one it is for the whole madrasa.
 * @property int|null $academic_session_id
 * @property int|null $department_id
 * @property string $title
 * @property string|null $description
 * @property string $program A key of SyllabusCatalog::PROGRAMS.
 * @property int|null $program_id The madrasa's own program, if it is one.
 * @property bool $is_template
 * @property string $status See STATUSES.
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $updated_at
 * @property-read Branch|null $branch
 * @property-read AcademicSession|null $session
 * @property-read AdmissionDepartment|null $department
 * @property-read SyllabusProgram|null $ownProgram
 */
class Syllabus extends TenantOwnedModel
{
    public const STATUSES = ['draft', 'published', 'archived'];

    protected $table = 'syllabi';

    protected $fillable = [
        'branch_id', 'academic_session_id', 'department_id', 'title', 'description',
        'program', 'program_id', 'is_template', 'status', 'archived_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['is_template' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /** @return BelongsTo<AdmissionDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(AdmissionDepartment::class, 'department_id');
    }

    /** @return BelongsTo<SyllabusProgram, $this> */
    public function ownProgram(): BelongsTo
    {
        return $this->belongsTo(SyllabusProgram::class, 'program_id');
    }

    /** @return HasMany<SyllabusVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SyllabusVersion::class)->orderByDesc('number');
    }

    /** @return HasMany<SyllabusAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(SyllabusAssignment::class);
    }
}
