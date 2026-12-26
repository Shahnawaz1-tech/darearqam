<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What the platform owner did, and to which madrasa. Rows are only added.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property int|null $actor_id
 * @property string $action
 * @property string|null $note
 * @property array<string, mixed>|null $changes
 * @property Carbon|null $created_at
 * @property-read User|null $actor
 */
class PlatformAuditLog extends Model
{
    protected $fillable = ['tenant_id', 'actor_id', 'action', 'note', 'changes'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    /**
     * Writes one entry. A change is written as "field: [before, after]".
     *
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     */
    public static function record(?User $actor, string $action, ?string $note = null, array $changes = [], ?Tenant $madrasa = null): self
    {
        return self::query()->create([
            'tenant_id' => $madrasa?->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'note' => $note === null ? null : mb_substr($note, 0, 500),
            'changes' => $changes ?: null,
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
