<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to the academic setup: who did what, and when.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property int|null $user_id
 * @property string $action
 * @property string $subject_type
 * @property int|null $subject_id
 * @property string $title
 * @property array<string, mixed>|null $details
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class AcademicActivity extends TenantOwnedModel
{
    protected $fillable = ['branch_id', 'user_id', 'action', 'subject_type', 'subject_id', 'title', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
