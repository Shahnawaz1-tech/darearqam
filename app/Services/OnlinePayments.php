<?php

namespace App\Services;

use App\Enums\OnlineGateway;
use App\Enums\PlatformRole;
use App\Http\Middleware\SecurityHeaders;
use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanMoneyNotification;
use App\Services\Gateways\Found;
use App\Services\Gateways\GatewayProblem;
use App\Services\Gateways\OpensWithForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Paying a plan invoice with a payment gateway. What a browser says is never
 * believed: the payer coming back, the gateway's own call and the regular check
 * all do the same, they ask the gateway from this server and write down what it
 * answers, once.
 */
class OnlinePayments
{
    /** An attempt that nobody finished is not asked about any longer than this. */
    private const DAYS = 3;

    public function __construct(private readonly PlanBilling $billing) {}

    /** @return list<array{id: string, name: string, phone: bool}> */
    public function forPayer(): array
    {
        return array_map(fn (PaymentGateway $gateway): array => [
            'id' => $gateway->name->value, 'name' => $gateway->name->label(), 'phone' => $gateway->name->needsPhone(),
        ], PaymentGateway::open());
    }

    /**
     * Begins paying what is left on an invoice of this madrasa.
     *
     * @return array{PlanCheckout, string|null} the attempt, and the page to go to if there is one
     */
    public function pay(Tenant $madrasa, User $payer, int $invoiceId, OnlineGateway $which, ?string $phone): array
    {
        $gateway = PaymentGateway::named($which);
        if ($gateway === null || ! $gateway->isOpen()) {
            $this->refuse(__('Paying with :gateway is not possible at the moment.', ['gateway' => $which->label()]));
        }

        // Two people, or one who presses twice, must not begin to pay the same invoice together.
        $lock = Cache::lock("plan-invoice-online:{$invoiceId}", 90);
        if (! $lock->get()) {
            $this->refuse(__('Someone has just begun to pay this invoice. Wait a minute and refresh the page.'));
        }

        try {
            // The last attempt may have come through without anybody returning here.
            PlanCheckout::query()->where('tenant_id', $madrasa->id)->where('invoice_id', $invoiceId)->where('state', PlanCheckout::OPEN)
                ->latest('id')->limit(3)->get()->each(fn (PlanCheckout $checkout) => $this->check($checkout));

            $invoice = PlanInvoice::query()->withPaid()->where('tenant_id', $madrasa->id)->findOrFail($invoiceId)->toRow($madrasa->today());
            if ($invoice['left'] === 0) {
                $this->refuse(__('There is nothing left to pay on this invoice. Refresh the page.'));
            }
            if ($invoice['waiting']) {
                $this->refuse(__('A payment for this invoice waits to be checked by the software office. Paying again would pay it twice.'));
            }

            return $this->begin($gateway, $payer, $invoice['left'], $phone, ['tenant_id' => $madrasa->id, 'invoice_id' => $invoiceId]);
        } finally {
            $lock->release();
        }
    }

    /**
     * A small payment of the platform owner, to see that the keys work.
     *
     * @return array{PlanCheckout, string|null}
     */
    public function test(PaymentGateway $gateway, User $owner, int $amount, ?string $phone): array
    {
        return $this->begin($gateway, $owner, $amount, $phone);
    }

    /** The page that opens a gateway which wants a signed form from the browser. */
    public function form(PlanCheckout $checkout): Response
    {
        $driver = $checkout->gateway->driver();
        $gateway = $this->gatewayOf($checkout);
        abort_unless($driver instanceof OpensWithForm && $gateway !== null && $checkout->state === PlanCheckout::OPEN, 404);

        $form = $driver->form($gateway, $checkout, $this->backUrl($checkout));
        SecurityHeaders::allowFormTo($form['url']);

        return response()->view('gateway-form', ['name' => $checkout->gateway->label(), ...$form])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'origin');
    }

    /** Asks the gateway how it stands. Without an answer nothing changes and it is asked again later. */
    public function check(PlanCheckout $checkout): PlanCheckout
    {
        try {
            return $this->ask($checkout);
        } catch (GatewayProblem $problem) {
            report($problem);

            return $checkout;
        }
    }

    /** The regular check, for payers who closed the page and news that never came. */
    public function checkOpen(): void
    {
        if (! PaymentGateway::ready()) {
            return;
        }
        $open = PlanCheckout::query()->where('state', PlanCheckout::OPEN);
        $silent = [];

        // Often in the first hour, then once an hour.
        (clone $open)->where(fn (Builder $due) => $due->where('created_at', '>=', now()->subHour())
            ->orWhereNull('checked_at')->orWhere('checked_at', '<=', now()->subHour()))
            ->orderBy('checked_at')->limit(25)->get()
            ->each(function (PlanCheckout $checkout) use (&$silent): void {
                if (in_array($checkout->gateway, $silent, true)) {
                    return;
                }
                try {
                    $this->ask($checkout);
                } catch (GatewayProblem $problem) {
                    report($problem);
                    $silent[] = $checkout->gateway;
                }
            });

        // These could not be asked about, for example because the keys are gone.
        (clone $open)->where('created_at', '<', now()->subDays(self::DAYS + 1))->update(['state' => PlanCheckout::EXPIRED, 'updated_at' => now()]);
    }

    /**
     * @param  array{tenant_id?: int, invoice_id?: int}  $for
     * @return array{PlanCheckout, string|null}
     */
    private function begin(PaymentGateway $gateway, User $payer, int $amount, ?string $phone, array $for = []): array
    {
        $checkout = PlanCheckout::query()->create([
            ...$for, 'gateway' => $gateway->name, 'live' => $gateway->live, 'amount' => $amount,
            'reference' => 'PC'.Str::upper(Str::random(18)), 'started_by' => $payer->id, 'started_by_name' => $payer->name,
        ]);

        try {
            ['url' => $url, 'reference' => $number] = $gateway->name->driver()->start($gateway, $checkout, $this->backUrl($checkout), $phone);
        } catch (GatewayProblem $problem) {
            report($problem);
            $checkout->forceFill(['state' => PlanCheckout::FAILED])->save();
            $this->refuse(__($for === []
                ? ':gateway did not accept the test payment, and nothing was taken. Check that the keys are complete and of the right kind.'
                : ':gateway did not accept the payment, and nothing was taken. Try again later, or pay into an account.', ['gateway' => $gateway->name->label()]));
        }
        $checkout->forceFill(['gateway_reference' => $number])->save();

        return [$gateway->name->needsPhone() ? $this->check($checkout) : $checkout, $url];
    }

    /** @throws GatewayProblem */
    private function ask(PlanCheckout $checkout): PlanCheckout
    {
        $gateway = $this->gatewayOf($checkout);
        if ($checkout->isSettled() || $gateway === null) {
            return $checkout;
        }

        return $this->settle($checkout, $checkout->gateway->driver()->look($gateway, $checkout));
    }

    /** Writes down the answer. The madrasa is locked first, as every step of PlanBilling does. */
    private function settle(PlanCheckout $checkout, Found $found): PlanCheckout
    {
        [$checkout, $payment, $until] = DB::transaction(function () use ($checkout, $found): array {
            $madrasa = $checkout->tenant_id === null ? null : Tenant::query()->whereKey($checkout->tenant_id)->lockForUpdate()->firstOrFail();
            $checkout = PlanCheckout::query()->whereKey($checkout->id)->lockForUpdate()->firstOrFail();
            if ($checkout->isSettled()) {
                return [$checkout, null, null];
            }
            $checkout->forceFill(['checked_at' => now()]);

            if (in_array($found->state, [Found::OPEN, Found::FAILED], true)) {
                // "Not known yet" about one that had already ended tells nothing new.
                $checkout->forceFill(['state' => match (true) {
                    $found->state === Found::FAILED => PlanCheckout::FAILED,
                    $checkout->state === PlanCheckout::OPEN && $checkout->created_at < now()->subDays(self::DAYS) => PlanCheckout::EXPIRED,
                    default => $checkout->state,
                }])->save();

                return [$checkout, null, null];
            }

            $problem = $found->mismatch($checkout->reference, $checkout->amount);
            $checkout->forceFill(['settled_at' => now(), 'state' => $problem === null ? PlanCheckout::PAID : PlanCheckout::REVIEW, 'problem' => $problem]);
            $payment = $until = null;
            if ($problem !== null) {
                $this->log('payment_online_odd', $checkout, $problem, $madrasa);
            } elseif ($madrasa === null) {
                $this->passed($checkout);
            } else {
                [$payment, $until] = $this->billing->online($madrasa, $checkout, $found->receipt ?? $checkout->reference);
                $checkout->plan_payment_id = $payment->id;
            }
            $checkout->save();

            return [$checkout, $payment, $until];
        });

        if ($payment !== null) {
            $this->tell($checkout, $payment, $until);
        } elseif ($checkout->wasChanged('state') && $checkout->state === PlanCheckout::REVIEW && $checkout->madrasa !== null) {
            PlanMoneyNotification::tell($this->office(), 'payment_online_odd', $checkout->madrasa, $checkout->reference, $checkout->amount);
        }

        return $checkout;
    }

    /** The keys work, as long as they are still the ones this test was begun with. */
    private function passed(PlanCheckout $checkout): void
    {
        $gateway = PaymentGateway::query()->where('name', $checkout->gateway->value)->lockForUpdate()->first();
        if ($gateway !== null && $gateway->live === $checkout->live && $gateway->keys_saved_at !== null && $gateway->keys_saved_at <= $checkout->created_at) {
            $gateway->forceFill(['tested_at' => now()])->save();
        }
        $this->log('gateway_tested', $checkout, $checkout->live ? 'live' : 'test');
    }

    private function tell(PlanCheckout $checkout, PlanPayment $payment, ?string $until): void
    {
        $madrasa = Tenant::query()->findOrFail($payment->tenant_id);
        $counts = $payment->state === PlanPayment::VERIFIED;
        PlanMoneyNotification::tell($this->office(), $counts ? 'payment_online' : 'payment_online_extra', $madrasa, $payment->number(), $payment->amount, until: $until);
        if ($counts && ! $madrasa->isGone()) {
            PlanMoneyNotification::tell($madrasa->owners(), 'payment_verified', $madrasa, $payment->number(), $payment->amount, until: $until);
        }
    }

    /** @return iterable<User> */
    private function office(): iterable
    {
        return User::query()->onPlatform(PlatformRole::Billing)->get();
    }

    /** The account the attempt was made with. Null when it was changed to test or to live since. */
    private function gatewayOf(PlanCheckout $checkout): ?PaymentGateway
    {
        $gateway = PaymentGateway::named($checkout->gateway);

        return $gateway !== null && $gateway->live === $checkout->live && $gateway->hasKeys() ? $gateway : null;
    }

    private function backUrl(PlanCheckout $checkout): string
    {
        return route('gateways.back', ['gateway' => $checkout->gateway->value, 'reference' => $checkout->reference]);
    }

    private function log(string $action, PlanCheckout $checkout, string $note, ?Tenant $madrasa = null): void
    {
        PlatformAuditLog::record($checkout->starter, $action, "{$checkout->gateway->label()} · {$checkout->reference} · Rs ".number_format($checkout->amount)." · {$note}", madrasa: $madrasa);
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['gateway' => $message]);
    }
}
