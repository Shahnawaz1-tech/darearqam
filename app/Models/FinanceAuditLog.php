<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * Who changed money, when and why. Written by App\Services\Finance\FinanceAudit.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string|null $actor_name
 * @property string $action
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $amount
 * @property array<string, mixed>|null $details
 * @property Carbon $created_at
 */
class FinanceAuditLog extends TenantOwnedModel
{
    protected $fillable = [
        'branch_id', 'actor_id', 'actor_name', 'action', 'subject_type', 'subject_id', 'amount', 'details',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('The money history is never changed.'));
        static::deleting(fn () => throw new \LogicException('The money history is never deleted.'));
    }

    protected function casts(): array
    {
        return ['amount' => 'integer', 'details' => 'array'];
    }
}
