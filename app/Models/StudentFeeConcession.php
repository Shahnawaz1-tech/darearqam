<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A standing concession for one student, taken off new challans.
 *
 * @property int $id
 * @property int $student_id
 * @property string $kind
 * @property int $value
 * @property string $applies_to
 * @property string $reason
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property string|null $approved_by_name
 * @property Carbon|null $ended_at
 * @property string|null $ended_by_name
 * @property string|null $end_reason
 * @property-read Student|null $student
 */
class StudentFeeConcession extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    /** The whole fee, a percentage of it, or a fixed amount. */
    public const KINDS = ['full', 'percent', 'amount'];

    protected $fillable = [
        'student_id', 'kind', 'value', 'applies_to', 'reason', 'starts_on', 'ends_on', 'approved_by', 'approved_by_name',
    ];

    protected function casts(): array
    {
        return ['value' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /** @param Builder<self> $query Not stopped by hand. It may still be over by date. */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    /** How much comes off this amount. */
    public function off(int $amount): int
    {
        return match ($this->kind) {
            'full' => $amount,
            'percent' => (int) round($amount * min(100, $this->value) / 100),
            default => min($amount, $this->value),
        };
    }
}
