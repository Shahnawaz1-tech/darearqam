<?php

namespace App\Http\Controllers;

use App\Enums\OnlineGateway;
use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use App\Services\Gateways\GatewayProblem;
use App\Services\Gateways\SendsNews;
use App\Services\OnlinePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where a payment gateway sends the payer back, and where it calls this server.
 * Both work without a session: a form that comes from another website has no
 * session cookie, and starting a new one here would sign the payer out.
 */
class GatewayCallbackController extends Controller
{
    /** Nothing that comes with the payer is read. The gateway itself is asked. */
    public function back(OnlineGateway $gateway, string $reference, OnlinePayments $online): RedirectResponse
    {
        abort_unless(PaymentGateway::ready(), 404);
        $checkout = $online->check(PlanCheckout::query()->where('gateway', $gateway->value)->where('reference', $reference)->firstOrFail());

        return redirect()->route($checkout->tenant_id === null ? 'platform.accounts.index' : 'admin.plan.index', ['online' => $reference], 303);
    }

    /** Signed news only makes this server ask. When it cannot, the gateway is told to try again later. */
    public function news(Request $request, OnlineGateway $gateway, OnlinePayments $online): Response
    {
        $driver = $gateway->driver();
        $account = PaymentGateway::named($gateway);
        abort_unless($account !== null && $driver instanceof SendsNews, 404);

        try {
            $number = $driver->heard($account, $request);
        } catch (GatewayProblem) {
            abort(403);
        }
        $checkout = $number === null ? null
            : PlanCheckout::query()->where('gateway', $gateway->value)->where('gateway_reference', $number)->first();

        // A payment of another shop on the same account is none of ours.
        return response()->noContent($checkout !== null && $online->check($checkout)->state === PlanCheckout::OPEN ? 503 : 204);
    }
}
