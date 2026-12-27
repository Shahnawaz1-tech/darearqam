<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Attendance\AttendanceSettings;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One student in one session of one day.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $student_id
 * @property int $class_id
 * @property int|null $section_id
 * @property Carbon $date
 * @property string $session
 * @property string $status
 * @property string|null $note
 * @property string|null $check_in
 * @property string|null $check_out
 * @property string|null $source
 * @property int|null $leave_request_id
 * @property int|null $marked_by
 * @property Carbon|null $marked_at
 * @property-read Student|null $student
 * @property-read MadrasaClass|null $class
 * @property-read StudentSection|null $section
 * @property-read User|null $markedBy
 */
class Attendance extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'student_id',
        'class_id',
        'section_id',
        'date',
        'session',
        'status',
        'note',
        'check_in',
        'check_out',
        'source',
        'leave_request_id',
        'marked_by',
        'marked_at',
        'is_demo',
    ];

    protected $casts = [
        'date' => 'date',
        'marked_at' => 'datetime',
    ];

    /** @return Attribute<Carbon, string> A day without a time, on every database, so that the unique index holds. */
    protected function date(): Attribute
    {
        return Attribute::set(fn (\DateTimeInterface|string $date): string => Carbon::parse($date)->toDateString());
    }

    /**
     * What a student and the parents read, the newest day first.
     *
     * @return list<array{id: int, date: string, session: string, status: string, check_in: string|null, check_out: string|null}>
     */
    public static function forFamily(int $studentId, int $limit = 30): array
    {
        $settings = app(AttendanceSettings::class);

        return array_values(self::query()->where('student_id', $studentId)
            ->orderByDesc('date')->orderBy('id')->limit($limit)
            ->get(['id', 'date', 'session', 'status', 'check_in', 'check_out'])
            ->map(fn (self $day): array => [
                'id' => $day->id,
                'date' => $day->date->toDateString(),
                'session' => $settings->name($day->session),
                'status' => $day->status,
                'check_in' => $day->check_in === null ? null : substr($day->check_in, 0, 5),
                'check_out' => $day->check_out === null ? null : substr($day->check_out, 0, 5),
            ])->all());
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'section_id');
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
