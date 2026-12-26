<?php

namespace App\Services;

use App\Models\PlanInvoice;
use App\Models\PlatformAccount;
use App\Support\MoneyText;
use Illuminate\Http\Response;

/**
 * An invoice of the platform owner on paper. The browser prints it, so Urdu
 * comes out as it appears on screen. Callers authorise.
 */
class PlanInvoicePrinter
{
    public function __construct(private readonly SiteContent $site) {}

    public function page(PlanInvoice $invoice): Response
    {
        $invoice->load('madrasa');
        $payments = $invoice->payments()->live()->orderBy('paid_on')->orderBy('id')->get();
        $paid = $payments->sum(fn ($payment): int => $payment->amount - $payment->refunded);
        $left = $invoice->cancelled_at === null ? max(0, $invoice->amount - $paid) : 0;
        $site = $this->site->all();

        return response()
            ->view('documents.plan-invoice', [
                'invoice' => $invoice,
                'payments' => $payments,
                'left' => $left,
                // Nothing to pay, nowhere to send money: that would invite paying twice.
                'accounts' => $left > 0 ? PlatformAccount::forPayer() : [],
                'office' => array_filter([
                    $site['contact_address'][app()->getLocale()] ?? '', $site['contact_phone'], $site['contact_email'],
                ]),
                'rtl' => in_array(app()->getLocale(), ['ur', 'ar'], true),
                'money' => MoneyText::rupees(...),
                'day' => MoneyText::day(...),
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
