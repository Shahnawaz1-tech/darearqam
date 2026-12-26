<?php

namespace App\Models;

use App\Enums\OnlineGateway;
use App\Models\Concerns\KeepsMoneyRecords;
use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One attempt to pay an invoice with a payment gateway. It is no money by
 * itself: once the gateway confirms it to this server, it gets a PlanPayment.
 * Without a madrasa it is a test payment of the platform owner.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property int|null $invoice_id
 * @property OnlineGateway $gateway
 * @property bool $live
 * @property string $reference
 * @property string|null $gateway_reference
 * @property int $amount
 * @property string $state
 * @property string|null $problem
 * @property int|null $plan_payment_id
 * @property int|null $started_by
 * @property string|null $started_by_name
 * @property Carbon|null $checked_at
 * @property Carbon|null $settled_at
 * @property Carbon $created_at
 * @property-read Tenant|null $madrasa
 * @property-read PlanInvoice|null $invoice
 * @property-read User|null $starter
 */
class PlanCheckout extends Model
{
    use KeepsMoneyRecords, OnPlatform;

    /** Nobody knows yet how it ended. */
    public const OPEN = 'open';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    /** Never finished. It is not asked about any more. */
    public const EXPIRED = 'expired';

    /** What the gateway says does not fit what was asked for, so a person has to look. */
    public const REVIEW = 'review';

    protected $attributes = ['state' => self::OPEN];

    protected $fillable = ['tenant_id', 'invoice_id', 'gateway', 'live', 'reference', 'amount', 'started_by', 'started_by_name'];

    protected function casts(): array
    {
        return [
            'gateway' => OnlineGateway::class, 'live' => 'boolean', 'amount' => 'integer',
            'checked_at' => 'datetime', 'settled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return BelongsTo<PlanInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlanInvoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** Nothing changes it any more. A failed one can still turn out to be paid. */
    public function isSettled(): bool
    {
        return in_array($this->state, [self::PAID, self::REVIEW], true);
    }

    /** @return array<string, mixed> what the person who pays sees */
    public function toRow(): array
    {
        return [
            'reference' => $this->reference,
            'gateway' => $this->gateway->label(),
            'onPhone' => $this->gateway->needsPhone(),
            'amount' => $this->amount,
            'state' => $this->state,
            'invoice' => $this->invoice?->number(),
        ];
    }
}
