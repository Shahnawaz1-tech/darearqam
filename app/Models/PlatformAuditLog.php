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

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
