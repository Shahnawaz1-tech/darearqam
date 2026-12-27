<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period in the week. Weekday 0 is Sunday. Without a section it is for the
 * whole class.
 *
 * @property int $id
 * @property int $class_id
 * @property int|null $section_id
 * @property int|null $subject_id
 * @property int|null $teacher_id
 * @property int $weekday
 * @property string $starts_at
 * @property string $ends_at
 * @property string|null $room
 * @property string|null $live_url
 * @property-read MadrasaClass|null $class
 * @property-read StudentSection|null $section
 * @property-read Subject|null $subject
 * @property-read Course|null $course
 * @property-read User|null $teacher
 */
class TimetableSlot extends TenantOwnedModel
{
    protected $fillable = [
        'class_id', 'section_id', 'subject_id', 'course_id', 'weekday', 'starts_at', 'ends_at',
        'room', 'topic', 'teacher_id', 'live_url',
    ];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /**
     * The week of one student: periods of the whole class and of their own
     * section, never of another section.
     *
     * @return list<array<string, mixed>>
     */
    public static function forFamily(Student $student): array
    {
        if ($student->class_id === null) {
            return [];
        }

        return self::week(self::query()
            ->where('class_id', $student->class_id)
            ->where(fn ($query) => $query->whereNull('section_id')
                ->when($student->section_id !== null, fn ($own) => $own->orWhere('section_id', $student->section_id))));
    }

    /**
     * The whole week of a class, with the section where a period is for one only.
     *
     * @param  list<int>|null  $sectionIds  Only these sections, besides what is for the whole class.
     * @return list<array<string, mixed>>
     */
    public static function forClass(int $classId, ?array $sectionIds = null): array
    {
        return self::week(self::query()->where('class_id', $classId)
            ->when($sectionIds !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own->whereNull('section_id')->orWhereIn('section_id', $sectionIds))));
    }

    /**
     * @param  Builder<self>  $query
     * @return list<array<string, mixed>>
     */
    private static function week(Builder $query): array
    {
        return array_values($query
            ->with(['subject:id,name,tenant_id', 'course:id,title,tenant_id', 'teacher:id,name', 'section:id,name,tenant_id'])
            ->orderBy('weekday')->orderBy('starts_at')->get()
            ->map(fn (self $slot): array => [
                'id' => $slot->id,
                'weekday' => $slot->weekday,
                'startsAt' => substr($slot->starts_at, 0, 5),
                'endsAt' => substr($slot->ends_at, 0, 5),
                'subject' => $slot->subject->name ?? $slot->course?->title,
                'section' => $slot->section?->name,
                'teacher' => $slot->teacher?->name,
                'room' => $slot->room,
                'liveUrl' => in_array(parse_url((string) $slot->live_url, PHP_URL_SCHEME), ['http', 'https'], true) ? $slot->live_url : null,
            ])->all());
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

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
