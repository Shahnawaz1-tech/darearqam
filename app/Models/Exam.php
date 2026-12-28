<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use App\Models\Scopes\TenantScope;

class Exam extends Model
{

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    use BelongsToTenant;

    protected $fillable = [
        'class_id', 'title', 'type', 'exam_date', 'session', 'academic_year',
        'starts_at', 'ends_at', 'hall', 'is_published', 'published_at', 'is_demo',
        'result_rules', 'cancelled_at', 'cancel_reason', 'datesheet_announced_at',
        'academic_session_id', 'marks_due_on',
    ];

    protected $casts = [
        'exam_date'    => 'date',
        'is_published' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'published_at' => 'datetime',
        'result_rules' => 'array',
        'cancelled_at' => 'datetime',
        'datesheet_announced_at' => 'datetime',
        'marks_due_on' => 'date',
    ];

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * The sections it is for. None: the whole class.
     *
     * @return BelongsToMany<StudentSection, $this>
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(StudentSection::class, 'exam_sections', 'exam_id', 'section_id')->withTimestamps()->orderBy('student_sections.name');
    }

    /** @return list<int>|null Null: the whole class. */
    public function sectionIds(): ?array
    {
        $ids = array_values(array_map(intval(...), $this->sections->modelKeys()));

        return $ids === [] ? null : $ids;
    }

    /** @param list<int> $ids Of its class. None: the whole class. */
    public function limitTo(array $ids): void
    {
        $this->sections()->syncWithPivotValues($ids, ['tenant_id' => $this->tenant_id]);
        $this->unsetRelation('sections');
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    /**
     * Without the exams held only for sections a teacher does not have.
     *
     * @param  Builder<self>  $query
     * @param  array<int, list<int>>  $limits  Class id => sections, for classes the teacher has in part
     * @return Builder<self>
     */
    public function scopeForSections(Builder $query, array $limits): Builder
    {
        return $limits === [] ? $query : $query->where(fn (Builder $own) => $own->whereNotIn('exams.class_id', array_keys($limits))->orWhereDoesntHave('sections')
            ->orWhereHas('sections', fn (Builder $section) => $section->whereIn('student_sections.id', array_merge(...array_values($limits)))));
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /**
     * The next papers of a student, as they and their parents see them: only once
     * the office shows the date sheet, and only of subjects their section learns.
     * An exam without a date sheet comes as one line.
     *
     * @return list<array<string, mixed>>
     */
    public static function comingFor(Student $student, string $today, int $limit = 12): array
    {
        if ($student->class_id === null) {
            return [];
        }
        $learned = Subject::sectionsByClass([$student->class_id])[$student->class_id] ?? [];
        $others = array_keys(array_filter($learned, fn (array $sections): bool => ! in_array($student->section_id, $sections, true)));

        return array_values(self::query()->notCancelled()->where('exams.class_id', $student->class_id)
            ->leftJoin('exam_subjects', 'exam_subjects.exam_id', '=', 'exams.id')
            ->where(fn (Builder $query) => $query->whereNotNull('exams.datesheet_announced_at')->orWhere('exams.is_published', true))
            ->where(fn (Builder $query) => $query->whereNull('exam_subjects.subject_id')->orWhereNotIn('exam_subjects.subject_id', $others))
            ->where(fn (Builder $query) => $query->whereDoesntHave('sections')->orWhereHas('sections', fn (Builder $own) => $own->where('student_sections.id', $student->section_id)))
            ->whereRaw('date(COALESCE(exam_subjects.date, exams.exam_date)) >= ?', [$today])
            ->orderByRaw('COALESCE(exam_subjects.date, exams.exam_date)')->orderBy('exam_subjects.time')->orderBy('exam_subjects.id')->limit($limit)
            ->toBase()->get([
                'exams.id', 'exams.title', 'exams.type', 'exam_subjects.id as paper_id', 'exam_subjects.subject', 'exam_subjects.time', 'exam_subjects.ends_at',
                DB::raw('COALESCE(exam_subjects.date, exams.exam_date) as day'), DB::raw('COALESCE(exam_subjects.hall, exams.hall) as place'),
            ])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'paperId' => $row->paper_id === null ? null : (int) $row->paper_id,
                'title' => $row->title,
                'type' => $row->type,
                'subject' => $row->subject,
                'date' => substr((string) $row->day, 0, 10),
                'time' => $row->time === null ? null : substr((string) $row->time, 0, 5),
                'endsAt' => $row->ends_at === null ? null : substr((string) $row->ends_at, 0, 5),
                'hall' => $row->place,
            ])->all());
    }

    /**
     * @param  Builder<Exam>  $query
     * @return Builder<Exam>
     */
    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->whereNull('exams.cancelled_at');
    }
}
