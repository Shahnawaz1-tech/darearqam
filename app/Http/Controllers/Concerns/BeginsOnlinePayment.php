<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\OnlineGateway;
use App\Models\PlanCheckout;
use App\Services\Gateways\OpensWithForm;
use App\Support\Admissions\ApplicationRules;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

trait BeginsOnlinePayment
{
    /** The number of the wallet, for a gateway that asks on the phone. It is not stored. */
    private function wallet(Request $request, OnlineGateway $which): ?string
    {
        if (! $which->needsPhone()) {
            return null;
        }
        $phone = ApplicationRules::normalMobile(is_string($request->input('phone')) ? $request->input('phone') : null);

        return preg_match('/^03\d{9}$/', (string) $phone) === 1
            ? $phone
            : throw ValidationException::withMessages(['phone' => __('Write the mobile number of the wallet, for example 03001234567.')]);
    }

    /** To the gateway's page, or back to ours when the payer agrees on the phone. */
    private function toGateway(string $pages, PlanCheckout $checkout, ?string $url): Response
    {
        $own = $pages === 'admin.plan' ? 'admin.plan.online.open' : 'platform.accounts.gateways.open';

        return match (true) {
            $url !== null => Inertia::location($url),
            $checkout->gateway->driver() instanceof OpensWithForm => Inertia::location(route($own, $checkout->reference)),
            default => redirect()->route("{$pages}.index", ['online' => $checkout->reference]),
        };
    }
}
