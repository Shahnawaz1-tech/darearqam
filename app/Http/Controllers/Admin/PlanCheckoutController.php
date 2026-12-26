<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OnlineGateway;
use App\Http\Controllers\Concerns\BeginsOnlinePayment;
use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use App\Services\OnlinePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** The madrasa pays an invoice of the software office online. Always one of the open madrasa. */
class PlanCheckoutController extends Controller
{
    use BeginsOnlinePayment, WorksWithMoney;

    /** The amount is never taken from the page: it is what is left on the invoice. */
    public function store(Request $request, int $invoice, OnlinePayments $online): Response
    {
        $data = $request->validate(['gateway' => ['required', Rule::enum(OnlineGateway::class)]]);
        $which = OnlineGateway::from((string) $data['gateway']);

        return $this->toGateway('admin.plan', ...$online->pay($this->tenant(), $this->user($request), $invoice, $which, $this->wallet($request, $which)));
    }

    public function open(string $reference, OnlinePayments $online): HttpResponse
    {
        return $online->form($this->mine($reference));
    }

    public function check(string $reference, OnlinePayments $online): RedirectResponse
    {
        $online->check($this->mine($reference));

        return back();
    }

    private function mine(string $reference): PlanCheckout
    {
        abort_unless(PaymentGateway::ready(), 404);

        return PlanCheckout::query()->where('tenant_id', $this->tenant()->id)->where('reference', $reference)->firstOrFail();
    }
}
