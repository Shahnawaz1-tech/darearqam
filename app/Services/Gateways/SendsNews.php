<?php

namespace App\Services\Gateways;

use App\Models\PaymentGateway;
use Illuminate\Http\Request;

/** A gateway that calls this server when something was paid. */
interface SendsNews
{
    /**
     * Which payment signed news is about, by the gateway's own number. Null when
     * it is about something else.
     *
     * @throws GatewayProblem when the signature is missing or wrong
     */
    public function heard(PaymentGateway $gateway, Request $request): ?string;
}
