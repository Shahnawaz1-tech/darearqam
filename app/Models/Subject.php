<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $class_id
 * @property string $name
 * @property string|null $code
 * @property string|null $description
 * @property string|null $category
 * @property int|null $weekly_periods
 * @property int|null $teacher_id
 * @property-read MadrasaClass $class
 * @property-read User|null $teacher
 * @property bool $is_compulsory
 * @property int $sort_order
 * @property CarbonImmutable|null $archived_at
 * @property bool $is_active
 * @property int $total_marks
 * @property int $passing_marks
 */
class Subject extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'class_id', 'name', 'code', 'description', 'category', 'weekly_periods',
        'teacher_id', 'is_active', 'total_marks', 'passing_marks',
        'unit_type', 'total_units', 'is_compulsory', 'sort_order', 'is_demo',
    ];

    protected $casts = [
        'total_marks' => 'integer',
        'passing_marks' => 'integer',
        'weekly_periods' => 'integer',
        'is_active' => 'boolean',
        'total_units' => 'integer',
        'is_compulsory' => 'boolean',
        'sort_order' => 'integer',
        'archived_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A subject in use is never in the archive.
        static::saving(function (Subject $subject): void {
            if ($subject->is_active) {
                $subject->archived_at = null;
            }
        });
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /** @return BelongsToMany<MadrasaClass, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(MadrasaClass::class, 'class_subject', 'subject_id', 'class_id')
            ->withTimestamps();
    }

    /**
     * The sections with something of their own for this subject: see SectionSubject.
     *
     * @return HasMany<SectionSubject, $this>
     */
    public function sectionLinks(): HasMany
    {
        return $this->hasMany(SectionSubject::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_subject', 'subject_id', 'student_id')
            ->withTimestamps();
    }

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'teacher_subject', 'subject_id', 'teacher_id')
            ->withTimestamps();
    }

    /** @return HasMany<SyllabusTarget, $this> */
    public function syllabusTargets(): HasMany
    {
        return $this->hasMany(SyllabusTarget::class);
    }

    /** @return HasMany<Result, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    /**
     * What each class is taught: its own subjects and those it shares with
     * another class. Archived ones are left out.
     *
     * @param  array<int, int>  $classIds
     * @return Collection<int, list<int>> Class id => subject ids, only for classes with a subject.
     */
    public static function idsByClass(array $classIds, bool $onlyActive = true): Collection
    {
        $subjects = static::query()->whereNull('archived_at')->when($onlyActive, fn (Builder $query) => $query->where('is_active', true));
        $own = (clone $subjects)->whereIn('class_id', $classIds)->toBase()->get(['class_id', 'id as subject_id']);
        $shared = DB::table('class_subject')->whereIn('class_id', $classIds)->whereIn('subject_id', (clone $subjects)->select('id'))->get(['class_id', 'subject_id']);

        return $own->concat($shared)->groupBy('class_id')
            ->map(fn (Collection $rows): array => array_values($rows->map(fn (object $row): int => (int) $row->subject_id)->unique()->all()));
    }

    /**
     * Subjects that only some sections of a class learn. A class or subject that
     * is not listed is for the whole class.
     *
     * @param  array<int, int>  $classIds
     * @return array<int, array<int, list<int>>> Class id => subject id => section ids.
     */
    public static function sectionsByClass(array $classIds): array
    {
        $limits = [];
        $rows = DB::table('section_subject')->join('student_sections', 'student_sections.id', '=', 'section_subject.section_id')
            ->whereIn('student_sections.class_id', $classIds)->where('section_subject.is_limit', true)->orderBy('section_subject.section_id')
            ->get(['student_sections.class_id', 'section_subject.subject_id', 'section_subject.section_id']);
        foreach ($rows as $row) {
            $limits[(int) $row->class_id][(int) $row->subject_id][] = (int) $row->section_id;
        }

        return $limits;
    }

    /**
     * The subjects of a class and section, as the student and parents see them.
     *
     * @return list<array<string, mixed>>
     */
    public static function forFamily(?int $classId, ?int $sectionId): array
    {
        if ($classId === null) {
            return [];
        }

        // Only people of this madrasa are named.
        $here = fn ($query) => $query->whereHas('tenants', fn ($tenant) => $tenant->where('tenants.id', app(TenantContext::class)->current()?->getKey()));

        return array_values(self::query()->active()->taughtTo($classId, $sectionId)
            ->with(['teacher' => $here, 'sectionLinks' => fn ($query) => $query->where('section_id', $sectionId ?? 0), 'sectionLinks.teacher' => $here])
            ->orderBy('name')->get()
            ->map(fn (self $subject): array => [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code ?? '',
                'description' => $subject->description ?? '',
                'status' => 'active',
                'totalMarks' => (int) $subject->total_marks,
                'passingMarks' => (int) $subject->passing_marks,
                // The teacher of this section, if it has its own.
                'teacher' => $subject->sectionLinks->first()?->teacher->name ?? $subject->teacher->name ?? '',
            ])->all());
    }

    /**
     * What a student of this class and section learns: the subjects of the
     * class and those it shares, but not one that is for other sections.
     *
     * @param  Builder<Subject>  $query
     * @param  bool  $anySection  Every subject of the class, for whichever section.
     * @return Builder<Subject>
     */
    public function scopeTaughtTo(Builder $query, int $classId, ?int $sectionId, bool $anySection = false): Builder
    {
        $query->where(fn (Builder $taught) => $taught->where('subjects.class_id', $classId)
            ->orWhereIn('subjects.id', DB::table('class_subject')->where('class_id', $classId)->select('subject_id')));
        if ($anySection) {
            return $query;
        }

        $limited = DB::table('section_subject')->join('student_sections', 'student_sections.id', '=', 'section_subject.section_id')
            ->where('student_sections.class_id', $classId)->where('section_subject.is_limit', true)->select('section_subject.subject_id');

        return $query->where(fn (Builder $section) => $section->whereNotIn('subjects.id', $limited)
            ->orWhereIn('subjects.id', DB::table('section_subject')->where('section_id', $sectionId ?? 0)->where('is_limit', true)->select('subject_id')));
    }

    /**
     * @param  Builder<Subject>  $query
     * @return Builder<Subject>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
