<?php

namespace App\Http\Controllers\Concerns;

use App\Models\PlanPayment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The receipt a madrasa sent with a payment. Callers authorise. */
trait SendsPaymentProof
{
    private function sendProof(PlanPayment $payment): StreamedResponse
    {
        $path = (string) $payment->proof_path;
        abort_unless(str_starts_with($path, "tenants/{$payment->tenant_id}/plan-payments/") && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->download($path, $payment->proof_name ?? basename($path), [
            'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox',
        ]);
    }
}
