<?php

namespace App\Services\Gateways;

use App\Models\PaymentGateway;
use App\Models\PlanCheckout;

/** How to talk to one payment gateway. A driver only talks: OnlinePayments decides what counts. */
interface GatewayDriver
{
    /** @return array<string, bool> the keys the gateway gives its merchant, and whether each one is needed */
    public function keys(): array;

    /**
     * Begins a payment.
     *
     * @return array{url: string|null, reference: string|null} where the payer goes, and the gateway's own number
     *
     * @throws GatewayProblem when nothing was begun
     */
    public function start(PaymentGateway $gateway, PlanCheckout $checkout, string $backUrl, ?string $phone): array;

    /**
     * Asks the gateway itself how a payment stands. This is the only thing that
     * makes a payment count.
     *
     * @throws GatewayProblem when it does not answer
     */
    public function look(PaymentGateway $gateway, PlanCheckout $checkout): Found;
}
