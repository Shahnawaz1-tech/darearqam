<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a syllabus, a teaching entry, a plan or a holiday.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property int|null $user_id
 * @property string $record_type
 * @property int $record_id
 * @property int|null $syllabus_id
 * @property string $action
 * @property string $title
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property string|null $reason
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class SyllabusAudit extends TenantOwnedModel
{
    protected $fillable = [
        'branch_id', 'user_id', 'record_type', 'record_id', 'syllabus_id', 'action', 'title', 'old_values', 'new_values', 'reason',
    ];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
