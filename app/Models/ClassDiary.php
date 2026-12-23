<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one teacher taught a class on one day.
 *
 * @property int $id
 * @property int $class_id
 * @property int $teacher_id
 * @property CarbonImmutable $date
 * @property string|null $topic
 * @property string|null $homework_note
 * @property-read MadrasaClass|null $class
 * @property-read User|null $teacher
 */
class ClassDiary extends TenantOwnedModel
{
    protected $table = 'class_diary';

    protected $fillable = ['class_id', 'teacher_id', 'date', 'topic', 'homework_note'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date'];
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

    /**
     * The latest days of a class, as the student and parents see them.
     *
     * @return list<array<string, mixed>>
     */
    public static function forFamily(?int $classId): array
    {
        return array_values(self::query()->with('teacher:id,name')->where('class_id', $classId ?? 0)
            ->orderByDesc('date')->orderByDesc('id')->limit(30)->get()
            ->map(fn (self $entry): array => [
                'id' => $entry->id,
                'date' => $entry->date->toDateString(),
                'topic' => $entry->topic,
                'homework' => $entry->homework_note,
                'teacher' => $entry->teacher?->name,
            ])->all());
    }
}
