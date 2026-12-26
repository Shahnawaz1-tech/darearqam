<?php

namespace App\Services\Gateways;

use App\Models\PaymentGateway;
use App\Models\PlanCheckout;

/** A gateway whose page is opened by sending it a signed form from the payer's browser. */
interface OpensWithForm
{
    /** @return array{url: string, fields: array<string, string>} */
    public function form(PaymentGateway $gateway, PlanCheckout $checkout, string $backUrl): array;
}
