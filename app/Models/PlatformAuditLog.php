<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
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
 * @property-read Tenant|null $madrasa
 */
class PlatformAuditLog extends Model
{
    use OnPlatform;

    /** Every action that is written, by what it is about. The activity page filters by these. */
    public const GROUPS = [
        'madrasas' => [
            'applied', 'approved', 'rejected', 'registered', 'details_changed', 'suspended', 'reactivated', 'deleted', 'restored',
            'erase_started', 'erase_retried', 'erase_failed', 'records_erased', 'erased', 'brought_back',
            'admin_created', 'admin_invited', 'admin_link_made',
            'database_own', 'database_shared', 'database_failed', 'database_retried',
        ],
        'plans' => [
            'subscription_changed', 'subscription_renewed', 'subscription_cancelled', 'subscription_resumed',
            'plan_created', 'plan_changed', 'plan_deleted', 'trial_rules_changed',
            'reminded_month', 'reminded_week', 'reminded_day', 'reminded_ended', 'reminded_read_only', 'reminded_storage',
        ],
        'money' => [
            'invoice_created', 'invoice_cancelled', 'reminded_invoice', 'payment_recorded', 'payment_sent', 'payment_verified', 'payment_refused',
            'payment_cancelled', 'payment_refunded', 'refund_cancelled', 'account_saved', 'account_removed',
            'payment_online', 'payment_online_extra', 'payment_online_odd',
            'gateway_saved', 'gateway_tested', 'gateway_on', 'gateway_off',
        ],
        'people' => [
            'owner_added', 'owner_removed', 'staff_added', 'staff_role_changed', 'staff_removed', 'staff_link_made',
            'two_factor_on', 'two_factor_off',
        ],
        'website' => [
            'domain_added', 'domain_verified', 'domain_main', 'domain_not_main', 'domain_removed',
            'demo_request_changed', 'site_changed',
        ],
        'server' => ['backup_asked', 'site_brought_back'],
    ];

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

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return array<string, mixed> one line of a list. Load "actor" first. */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'note' => $this->note,
            // Not $this->changes: inside a model that is Laravel's own list, not the column.
            'changes' => (object) ($this->getAttribute('changes') ?? []),
            'by' => $this->actor?->name,
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
