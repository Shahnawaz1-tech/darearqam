<?php

namespace App\Services;

use App\Enums\PlatformRole;
use App\Models\PlanCheckout;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlanRefund;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanMoneyNotification;
use App\Support\SafeOriginalFilename;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Money between a madrasa and the platform owner: invoices, payments, the check
 * of payments the madrasa sent, and refunds. Nothing here is the madrasa's own
 * books. The plan's last day moves only when the owner gives a new one, or when a
 * payment gateway confirmed that an invoice is paid. Every step locks the madrasa
 * and is written to the platform's own log.
 */
class PlanBilling
{
    /** Where a new invoice or a new last day makes sense. */
    private const OPENED = [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED];

    public function __construct(private readonly MadrasaSubscriptions $subscriptions) {}

    /**
     * The same form sent twice is one invoice.
     *
     * @param  array{title: string, period_from: string|null, period_to: string|null, amount: int, issued_on: string, due_on: string, note: string|null, request_key: string}  $data
     */
    public function invoice(Tenant $madrasa, User $actor, array $data): PlanInvoice
    {
        $invoice = DB::transaction(function () use ($madrasa, $actor, $data): PlanInvoice {
            $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
            $same = PlanInvoice::query()->where('tenant_id', $madrasa->id)->where('request_key', $data['request_key'])->first();
            if ($same !== null) {
                return $same;
            }
            $invoice = PlanInvoice::query()->create([
                ...$data, 'tenant_id' => $madrasa->id, 'created_by' => $actor->id, 'created_by_name' => $actor->name,
            ]);
            $this->log($madrasa, $actor, 'invoice_created', $invoice);

            return $invoice;
        });

        if ($invoice->wasRecentlyCreated) {
            $this->tellOwners('invoice', $invoice);
        }

        return $invoice;
    }

    /** Only while no money is on it: that is paid back or cancelled first. */
    public function cancelInvoice(PlanInvoice $invoice, User $actor, string $reason): void
    {
        DB::transaction(function () use ($invoice, $actor, $reason): void {
            $madrasa = $this->lockAny($invoice->tenant_id);
            $invoice = PlanInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->cancelled_at !== null) {
                return;
            }
            if ($invoice->paid() > 0) {
                throw ValidationException::withMessages(['reason' => __('Money was paid on this invoice. Pay it back or cancel the payment first.')]);
            }
            if ($invoice->payments()->where('state', PlanPayment::WAITING)->exists()) {
                throw ValidationException::withMessages(['reason' => __('A payment for this invoice waits to be checked. Confirm or refuse it first.')]);
            }
            $this->markCancelled($invoice, $actor, $reason);
            $this->log($madrasa, $actor, 'invoice_cancelled', $invoice, $reason);
        });
    }

    /**
     * A payment the platform owner saw arrive, so it counts at once. The end date
     * moves only when a new one is given with it.
     *
     * @param  array{amount: int, paid_on: string, method: string, reference: string|null, note: string|null, request_key: string, invoice_id: int|null, access_ends_on: string|null}  $data
     */
    public function record(Tenant $madrasa, User $actor, array $data): PlanPayment
    {
        return DB::transaction(function () use ($madrasa, $actor, $data): PlanPayment {
            $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
            ['access_ends_on' => $endsOn] = $data;
            unset($data['access_ends_on']);

            $same = $this->sameForm($madrasa, $data['request_key']);
            if ($same !== null) {
                return $same;
            }
            $this->mustTake($madrasa, $data['invoice_id']);

            $payment = PlanPayment::query()->create([
                ...$data, 'tenant_id' => $madrasa->id, 'recorded_by' => $actor->id, 'recorded_by_name' => $actor->name,
                'checked_at' => now(), 'checked_by_name' => $actor->name,
            ]);
            $this->log($madrasa, $actor, 'payment_recorded', $payment, changes: $this->moveEnd($madrasa, $actor, $endsOn));

            return $payment;
        });
    }

    /**
     * A payment the madrasa says it made. It counts for nothing until verify().
     *
     * @param  array{amount: int, paid_on: string, method: string, reference: string|null, note: string|null, request_key: string, invoice_id: int|null}  $data
     */
    public function send(Tenant $madrasa, User $sender, array $data, ?UploadedFile $proof): PlanPayment
    {
        $path = $proof?->store("tenants/{$madrasa->id}/plan-payments", 'private') ?: null;
        $forget = fn () => $path === null || Storage::disk('private')->delete($path);

        try {
            $payment = DB::transaction(function () use ($madrasa, $sender, $data, $proof, $path): PlanPayment {
                $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
                $same = $this->sameForm($madrasa, $data['request_key']);
                if ($same !== null) {
                    return $same;
                }
                $this->mustTake($madrasa, $data['invoice_id']);
                if ($data['reference'] !== null && PlanPayment::query()->where('tenant_id', $madrasa->id)->where('reference', $data['reference'])
                    ->where('state', '!=', PlanPayment::REFUSED)->whereNull('cancelled_at')->exists()) {
                    throw ValidationException::withMessages(['reference' => __('A payment with this transaction number is already in the list.')]);
                }
                $payment = PlanPayment::query()->create([
                    ...$data, 'tenant_id' => $madrasa->id, 'recorded_by' => $sender->id, 'recorded_by_name' => $sender->name,
                    'state' => PlanPayment::WAITING, 'from_madrasa' => true, 'proof_path' => $path,
                    'proof_name' => $path === null ? null : SafeOriginalFilename::fromUpload($proof),
                ]);
                $this->log($madrasa, $sender, 'payment_sent', $payment);

                return $payment;
            });
        } catch (Throwable $error) {
            $forget();
            throw $error;
        }

        if (! $payment->wasRecentlyCreated) {
            // The first copy of this form has already kept its own file.
            $forget();

            return $payment;
        }

        PlanMoneyNotification::tell(User::query()->onPlatform(PlatformRole::Billing)->get(), 'payment_sent', $madrasa, $payment->number(), $payment->amount);

        return $payment;
    }

    /**
     * Money that a payment gateway confirmed to this server. It counts at once, and
     * an invoice that is fully paid gives the plan until the end of its period.
     * When the invoice was cancelled or paid in the meantime, the money waits for a
     * person instead. The caller holds the lock on the madrasa.
     *
     * @return array{PlanPayment, string|null} the payment, and the plan's new last day if it moved
     */
    public function online(Tenant $madrasa, PlanCheckout $checkout, string $receipt): array
    {
        $invoice = PlanInvoice::query()->withPaid()->where('tenant_id', $madrasa->id)->findOrFail($checkout->invoice_id);
        $left = $invoice->cancelled_at === null ? $invoice->amount - (int) $invoice->getAttribute('paid') : 0;
        $counts = $checkout->amount <= $left;
        $gateway = $checkout->gateway->label();

        $payment = PlanPayment::query()->create([
            'tenant_id' => $madrasa->id, 'invoice_id' => $counts ? $invoice->id : null, 'amount' => $checkout->amount,
            'paid_on' => $madrasa->today(), 'method' => $checkout->gateway->method(), 'reference' => mb_substr($receipt, 0, 100),
            'note' => "{$gateway} · {$invoice->number()}", 'recorded_by' => $checkout->started_by, 'recorded_by_name' => $checkout->started_by_name,
            // Always the same for this attempt, so the table itself refuses a second payment for it.
            'request_key' => Uuid::uuid5(Uuid::NAMESPACE_URL, "plan-checkout:{$checkout->reference}")->toString(),
            'state' => $counts ? PlanPayment::VERIFIED : PlanPayment::WAITING, 'from_madrasa' => true,
            'checked_at' => $counts ? now() : null, 'checked_by_name' => $counts ? $gateway : null,
        ]);
        $endsOn = $counts && $checkout->amount === $left ? $this->suggestedEnd($madrasa, $invoice) : null;
        $changes = $this->moveEnd($madrasa, $checkout->starter, $endsOn);
        $this->log($madrasa, $checkout->starter, $counts ? 'payment_online' : 'payment_online_extra', $payment, $payment->note, $changes);

        return [$payment, $changes === [] ? null : $endsOn];
    }

    /** The money is there. It counts from now on, for the invoice given here. */
    public function verify(PlanPayment $payment, User $actor, ?int $invoiceId, ?string $endsOn): void
    {
        $payment = DB::transaction(function () use ($payment, $actor, $invoiceId, $endsOn): PlanPayment {
            // Without a new last day nothing about the madrasa changes, so a closed one is fine too.
            $madrasa = $this->lockAny($payment->tenant_id);
            if ($endsOn !== null) {
                $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
            }
            $payment = $this->waiting($payment);
            if ($invoiceId !== $payment->invoice_id) {
                $this->mustTake($madrasa, $invoiceId);
            }
            $payment->forceFill([
                'state' => PlanPayment::VERIFIED, 'invoice_id' => $invoiceId, 'checked_at' => now(), 'checked_by_name' => $actor->name,
            ])->save();
            $this->log($madrasa, $actor, 'payment_verified', $payment, changes: $this->moveEnd($madrasa, $actor, $endsOn));

            return $payment;
        });

        $this->tellOwners('payment_verified', $payment);
    }

    public function refuse(PlanPayment $payment, User $actor, string $reason): void
    {
        $payment = DB::transaction(function () use ($payment, $actor, $reason): PlanPayment {
            $madrasa = $this->lockAny($payment->tenant_id);
            $payment = $this->waiting($payment);
            $payment->forceFill([
                'state' => PlanPayment::REFUSED, 'refuse_reason' => $reason, 'checked_at' => now(), 'checked_by_name' => $actor->name,
            ])->save();
            $this->log($madrasa, $actor, 'payment_refused', $payment, $reason);

            return $payment;
        });

        $this->tellOwners('payment_refused', $payment, $reason);
    }

    /** A wrong payment stays in the list and stops counting. The end date is left alone. */
    public function cancelPayment(PlanPayment $payment, User $actor, string $reason): void
    {
        DB::transaction(function () use ($payment, $actor, $reason): void {
            $madrasa = $this->lockAny($payment->tenant_id);
            $payment = PlanPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->cancelled_at !== null) {
                return;
            }
            if ($payment->state !== PlanPayment::VERIFIED) {
                throw ValidationException::withMessages(['reason' => __('This payment was never confirmed, so there is nothing to cancel.')]);
            }
            if ($payment->refunded > 0) {
                throw ValidationException::withMessages(['reason' => __('Money of this payment was paid back. Cancel the refund first.')]);
            }
            $this->markCancelled($payment, $actor, $reason);
            $this->log($madrasa, $actor, 'payment_cancelled', $payment, $reason);
        });
    }

    /**
     * Writes down money that was paid back. The money itself is sent by hand.
     *
     * @param  array{amount: int, refunded_on: string, method: string, reference: string|null, reason: string, request_key: string}  $data
     */
    public function refund(PlanPayment $payment, User $actor, array $data): PlanRefund
    {
        $refund = DB::transaction(function () use ($payment, $actor, $data): PlanRefund {
            $madrasa = $this->lockAny($payment->tenant_id);
            $payment = PlanPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $same = $payment->refunds()->where('request_key', $data['request_key'])->first();
            if ($same !== null) {
                return $same;
            }
            if ($data['amount'] > $payment->refundable()) {
                throw ValidationException::withMessages(['amount' => $payment->refundable() === 0
                    ? __('Nothing of this payment can be paid back.')
                    : __('Only Rs :amount of this payment can still be paid back.', ['amount' => number_format($payment->refundable())])]);
            }
            if ($data['refunded_on'] < $payment->paid_on->toDateString()) {
                throw ValidationException::withMessages(['refunded_on' => __('This is before the day the madrasa paid.')]);
            }
            $refund = $payment->refunds()->create([
                ...$data, 'tenant_id' => $payment->tenant_id, 'recorded_by' => $actor->id, 'recorded_by_name' => $actor->name,
            ]);
            $this->countRefunds($payment);
            $this->log($madrasa, $actor, 'payment_refunded', $refund, "{$payment->number()} · {$data['reason']}");

            return $refund;
        });

        if ($refund->wasRecentlyCreated) {
            $this->tellOwners('payment_refunded', $refund, $refund->reason);
        }

        return $refund;
    }

    /** A refund that was written down by mistake. */
    public function cancelRefund(PlanRefund $refund, User $actor, string $reason): void
    {
        DB::transaction(function () use ($refund, $actor, $reason): void {
            $madrasa = $this->lockAny($refund->tenant_id);
            $payment = PlanPayment::query()->whereKey($refund->plan_payment_id)->lockForUpdate()->firstOrFail();
            $refund = $payment->refunds()->whereKey($refund->id)->firstOrFail();
            if ($refund->cancelled_at !== null) {
                return;
            }
            $this->markCancelled($refund, $actor, $reason);
            $this->countRefunds($payment);
            $this->log($madrasa, $actor, 'refund_cancelled', $refund, "{$payment->number()} · {$reason}");
        });
    }

    /**
     * The last day a payment would usually give: that of its invoice, or one more
     * month or year. Only a suggestion, and null when there is nothing to suggest.
     */
    public function suggestedEnd(Tenant $madrasa, ?PlanInvoice $invoice): ?string
    {
        $startsOn = in_array($madrasa->status, self::OPENED, true) ? $this->subscriptions->renewsFrom($madrasa) : null;
        if ($startsOn === null) {
            return null;
        }
        if ($invoice !== null) {
            $end = $invoice->period_to?->toDateString();

            return $end !== null && $end >= $startsOn ? $end : null;
        }
        $months = $madrasa->lastSubscription?->billing === Subscription::YEARLY ? 12 : 1;

        return CarbonImmutable::parse($startsOn)->addMonthsNoOverflow($months)->subDay()->toDateString();
    }

    /**
     * Invoices a payment can be for, the oldest first.
     *
     * @return list<array{id: int, number: string, title: string, left: int, suggested: string|null}>
     */
    public function openInvoices(Tenant $madrasa): array
    {
        return array_values(PlanInvoice::query()->withPaid()->owing()->where('tenant_id', $madrasa->id)
            ->orderBy('due_on')->orderBy('id')->limit(50)->get()
            ->map(fn (PlanInvoice $invoice): array => [
                'id' => $invoice->id,
                'number' => $invoice->number(),
                'title' => $invoice->title,
                'left' => $invoice->amount - (int) $invoice->getAttribute('paid'),
                'suggested' => $this->suggestedEnd($madrasa, $invoice),
            ])->all());
    }

    private function lockAny(int $tenantId): Tenant
    {
        return Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
    }

    private function sameForm(Tenant $madrasa, string $key): ?PlanPayment
    {
        return PlanPayment::query()->where('tenant_id', $madrasa->id)->where('request_key', $key)->first();
    }

    /** The invoice has to be this madrasa's own and still valid. */
    private function mustTake(Tenant $madrasa, ?int $invoiceId): void
    {
        if ($invoiceId !== null && ! PlanInvoice::query()->whereKey($invoiceId)->where('tenant_id', $madrasa->id)->whereNull('cancelled_at')->exists()) {
            throw ValidationException::withMessages(['invoice_id' => __('This invoice cannot be paid any more. Refresh the page and try again.')]);
        }
    }

    private function waiting(PlanPayment $payment): PlanPayment
    {
        $payment = PlanPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
        if ($payment->state !== PlanPayment::WAITING) {
            throw ValidationException::withMessages(['payment' => __('This payment was already checked. Refresh the page.')]);
        }

        return $payment;
    }

    private function countRefunds(PlanPayment $payment): void
    {
        $payment->forceFill(['refunded' => (int) $payment->refunds()->live()->sum('amount')])->save();
    }

    /** @return array<string, array{0: string|null, 1: string}> the change for the log, if there is one */
    private function moveEnd(Tenant $madrasa, ?User $actor, ?string $endsOn): array
    {
        $before = $madrasa->access_ends_on?->toDateString();
        if ($endsOn === null || $endsOn === $before) {
            return [];
        }
        $this->subscriptions->paidUntil($madrasa, $actor, $endsOn);

        return ['access_ends_on' => [$before, $endsOn]];
    }

    private function markCancelled(PlanInvoice|PlanPayment|PlanRefund $row, User $actor, string $reason): void
    {
        $row->forceFill(['cancelled_at' => now(), 'cancelled_by_name' => $actor->name, 'cancel_reason' => $reason])->save();
    }

    private function tellOwners(string $event, PlanInvoice|PlanPayment|PlanRefund $row, ?string $reason = null): void
    {
        $madrasa = Tenant::query()->findOrFail($row->tenant_id);
        // Nobody can sign in to a deleted one, so there is nothing to open.
        if (! $madrasa->isGone()) {
            PlanMoneyNotification::tell($madrasa->owners(), $event, $madrasa, $row->number(), $row->amount, $reason);
        }
    }

    /** @param array<string, array{0: mixed, 1: mixed}> $changes */
    private function log(Tenant $madrasa, ?User $actor, string $action, PlanInvoice|PlanPayment|PlanRefund $row, ?string $note = null, array $changes = []): void
    {
        $words = $row->number().' · Rs '.number_format($row->amount);
        PlatformAuditLog::record($actor, $action, $note === null ? $words : "{$words} · {$note}", $changes, $madrasa);
    }
}
