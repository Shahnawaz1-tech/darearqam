<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use App\Models\Concerns\NumberedById;
use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the platform owner asks a madrasa to pay. What is paid on it is always
 * counted from its payments and never stored.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $title
 * @property Carbon|null $period_from
 * @property Carbon|null $period_to
 * @property int $amount
 * @property Carbon $issued_on
 * @property Carbon $due_on
 * @property string|null $note
 * @property string $request_key
 * @property string|null $created_by_name
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property-read Tenant|null $madrasa
 */
class PlanInvoice extends Model
{
    use KeepsMoneyRecords, NumberedById, OnPlatform;

    private const PREFIX = 'INV-';

    /** Payments that count, less what was paid back. */
    private const PAID = '(SELECT COALESCE(SUM(p.amount - p.refunded), 0) FROM plan_payments p'
        ." WHERE p.invoice_id = plan_invoices.id AND p.state = 'verified' AND p.cancelled_at IS NULL)";

    protected $fillable = [
        'tenant_id', 'title', 'period_from', 'period_to', 'amount', 'issued_on', 'due_on', 'note', 'request_key',
        'created_by', 'created_by_name',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer', 'period_from' => 'date', 'period_to' => 'date', 'issued_on' => 'date',
            'due_on' => 'date', 'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return HasMany<PlanPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(PlanPayment::class, 'invoice_id');
    }

    /**
     * Something is still to be paid on it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOwing(Builder $query): void
    {
        $query->whereNull('plan_invoices.cancelled_at')->whereRaw('plan_invoices.amount > '.self::PAID);
    }

    /** @param Builder<self> $query */
    public function scopeLate(Builder $query, string $today): void
    {
        $this->scopeOwing($query);
        $query->whereDate('due_on', '<', $today);
    }

    /** @param Builder<self> $query */
    public function scopeSettled(Builder $query): void
    {
        $query->whereNull('plan_invoices.cancelled_at')->whereRaw('plan_invoices.amount <= '.self::PAID);
    }

    /**
     * What toRow() needs, in the same query.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithPaid(Builder $query): void
    {
        $query->select('plan_invoices.*')->selectRaw(self::PAID.' AS paid')
            ->withExists(['payments as waiting' => fn (Builder $payments) => $payments->where('state', PlanPayment::WAITING)]);
    }

    /**
     * What is still to be paid on all of them together.
     *
     * @param  Builder<self>  $query
     */
    public static function owed(Builder $query): int
    {
        return (int) (clone $query)->owing()->sum(DB::raw('plan_invoices.amount - '.self::PAID));
    }

    /** @return Collection<array-key, int> what each madrasa still has to pay, by its id */
    public static function owedByMadrasa(): Collection
    {
        return self::query()->owing()->toBase()->select('tenant_id')->selectRaw('SUM(plan_invoices.amount - '.self::PAID.') as owed')
            ->groupBy('tenant_id')->pluck('owed', 'tenant_id')->map(fn (mixed $owed): int => (int) $owed);
    }

    public function paid(): int
    {
        return PlanPayment::received(PlanPayment::query()->where('invoice_id', $this->id));
    }

    /** @return array<string, mixed> one line of a list. Read it with withPaid(). */
    public function toRow(string $today): array
    {
        $paid = (int) $this->getAttribute('paid');
        $left = $this->cancelled_at === null ? max(0, $this->amount - $paid) : 0;

        return [
            'id' => $this->id,
            'number' => $this->number(),
            'title' => $this->title,
            'from' => $this->period_from?->toDateString(),
            'to' => $this->period_to?->toDateString(),
            'amount' => $this->amount,
            'paid' => $paid,
            'left' => $left,
            'issuedOn' => $this->issued_on->toDateString(),
            'dueOn' => $this->due_on->toDateString(),
            'status' => match (true) {
                $this->cancelled_at !== null => 'cancelled',
                $left === 0 => 'paid',
                $paid > 0 => 'partial',
                default => 'pending',
            },
            'late' => $left > 0 && $this->due_on->toDateString() < $today,
            // The madrasa sent a payment for it that nobody has checked yet.
            'waiting' => (bool) $this->getAttribute('waiting'),
            'note' => $this->note,
            'by' => $this->created_by_name,
            'cancelledBy' => $this->cancelled_by_name,
            'cancelReason' => $this->cancel_reason,
        ];
    }

    /** @return array<string, mixed> the same line for the madrasa, without names of the platform's people */
    public function toMadrasaRow(string $today): array
    {
        return [...$this->toRow($today), 'by' => null, 'cancelledBy' => null];
    }
}
