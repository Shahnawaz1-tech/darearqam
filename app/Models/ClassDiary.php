<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one teacher taught a class, or one section of it, on one day.
 *
 * @property int $id
 * @property int $class_id
 * @property int|null $section_id Empty: the whole class.
 * @property int|null $subject_id
 * @property int $teacher_id
 * @property CarbonImmutable $date
 * @property string|null $topic
 * @property string|null $classwork What the students did in the lesson.
 * @property string|null $homework_note
 * @property-read MadrasaClass|null $class
 * @property-read StudentSection|null $section
 * @property-read Subject|null $subject
 * @property-read User|null $teacher
 */
class ClassDiary extends TenantOwnedModel
{
    protected $table = 'class_diary';

    protected $fillable = ['class_id', 'section_id', 'subject_id', 'teacher_id', 'date', 'topic', 'classwork', 'homework_note'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date'];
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

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /**
     * The latest days of a student's class and own section, as the student and
     * parents see them.
     *
     * @return list<array<string, mixed>>
     */
    public static function forFamily(Student $student): array
    {
        return array_values(self::query()->with(['teacher:id,name', 'subject:id,name,tenant_id'])->where('class_id', $student->class_id ?? 0)
            ->where(fn (Builder $query) => $query->whereNull('section_id')->orWhere('section_id', $student->section_id ?? 0))
            ->orderByDesc('date')->orderByDesc('id')->limit(30)->get()
            ->map(fn (self $entry): array => [
                'id' => $entry->id,
                'date' => $entry->date->toDateString(),
                'subject' => $entry->subject?->name,
                'topic' => $entry->topic,
                'classwork' => $entry->classwork,
                'homework' => $entry->homework_note,
                'teacher' => $entry->teacher?->name,
            ])->all());
    }
}
