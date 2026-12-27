<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\SendsPaymentProof;
use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlatformAccount;
use App\Services\MadrasaStorage;
use App\Services\MadrasaSubscriptions;
use App\Services\OnlinePayments;
use App\Services\PlanBilling;
use App\Services\PlanInvoicePrinter;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What this madrasa has with the software office: its plan, invoices and
 * payments. Always of the open madrasa; an id from the address never decides.
 */
class MadrasaPlanController extends Controller
{
    use SendsPaymentProof, WorksWithMoney;

    public function index(Request $request, MadrasaSubscriptions $subscriptions, PlanLimits $limits, MadrasaStorage $storage, PlanBilling $billing, OnlinePayments $online): Response
    {
        $madrasa = $this->tenant()->loadMissing(['plan', 'lastSubscription']);
        $overview = $subscriptions->overview($madrasa);
        $today = $madrasa->today();
        $invoices = PlanInvoice::query()->where('tenant_id', $madrasa->id);

        return Inertia::render('admin/plan', [
            'plan' => [
                'plan' => $madrasa->plan?->name,
                'trial' => (bool) $madrasa->is_trial,
                'state' => $madrasa->accessState(),
                'ends_on' => $madrasa->access_ends_on?->toDateString(),
                'cancelled' => $overview['cancelled'] !== null,
                'billing' => $overview['now']['billing'] ?? null,
                'price' => $overview['now']['price'] ?? null,
            ],
            'usage' => [
                ...array_map(fn (string $kind): array => [
                    'kind' => $kind, 'used' => $limits->used($madrasa->id, $kind), 'limit' => $madrasa->planLimit($kind),
                ], PlanLimits::KINDS),
                ['kind' => PlanLimits::STORAGE, 'used' => $storage->used($madrasa), 'limit' => $storage->limit($madrasa)],
            ],
            'owed' => PlanInvoice::owed($invoices),
            'invoices' => (clone $invoices)->withPaid()->latest('issued_on')->latest('id')->paginate(10, pageName: 'invoices')
                ->withQueryString()->through(fn (PlanInvoice $invoice): array => $invoice->toMadrasaRow($today)),
            'payments' => PlanPayment::query()->where('tenant_id', $madrasa->id)->with(['invoice', 'refunds'])
                ->latest('paid_on')->latest('id')->paginate(10, pageName: 'payments')
                ->withQueryString()->through(fn (PlanPayment $payment): array => $payment->toMadrasaRow()),
            'openInvoices' => $billing->openInvoices($madrasa),
            'accounts' => PlatformAccount::forPayer(),
            'gateways' => $online->forPayer(),
            // The online payment this person just came back from.
            'checkout' => ($number = $this->text($request, 'online', 20)) !== '' && PaymentGateway::ready()
                ? PlanCheckout::query()->with('invoice')->where('tenant_id', $madrasa->id)->where('reference', $number)->first()?->toRow()
                : null,
        ]);
    }

    /** The madrasa says it has paid. The platform owner checks it before it counts. */
    public function pay(Request $request, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            ...$this->paymentRules('paid_on'),
            // Without either, nobody could find the money in an account. Cash was handed over in person.
            'reference' => [Rule::requiredIf(fn (): bool => $request->input('method') !== 'cash' && ! $request->hasFile('proof')), 'nullable', 'string', 'max:100'],
            'invoice_id' => ['nullable', 'integer'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], ['reference.required' => __('Write the transaction number, or add a photo of the receipt.')]);

        $payment = $billing->send($this->tenant(), $this->user($request), [
            'amount' => (int) $data['amount'],
            'paid_on' => (string) $data['paid_on'],
            'method' => (string) $data['method'],
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'request_key' => (string) $data['request_key'],
            'invoice_id' => isset($data['invoice_id']) ? (int) $data['invoice_id'] : null,
        ], $request->file('proof'));

        return back()->with('success', __('Payment :number is sent. It counts as soon as the software office has checked it.', ['number' => $payment->number()]));
    }

    public function invoice(int $invoice, PlanInvoicePrinter $printer): HttpResponse
    {
        return $printer->page(PlanInvoice::query()->where('tenant_id', $this->tenant()->id)->findOrFail($invoice));
    }

    public function proof(int $payment): StreamedResponse
    {
        return $this->sendProof(PlanPayment::query()->where('tenant_id', $this->tenant()->id)->findOrFail($payment));
    }
}
