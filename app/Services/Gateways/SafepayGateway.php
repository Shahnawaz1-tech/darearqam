<?php

namespace App\Services\Gateways;

use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/**
 * Safepay: cards, on Safepay's own page, so no card number ever comes here.
 * Written from Safepay's guide (docs/ONLINE_PAYMENTS.md names the pages).
 */
class SafepayGateway implements GatewayDriver, SendsNews
{
    use TalksToGateway;

    public function keys(): array
    {
        // Without the last one the regular check finds a payment, only a little later.
        return ['public_key' => true, 'secret_key' => true, 'webhook_secret' => false];
    }

    public function start(PaymentGateway $gateway, PlanCheckout $checkout, string $backUrl, ?string $phone): array
    {
        $begun = $this->answer('Safepay start', fn () => $this->signedIn($gateway)->post($gateway->url('/order/payments/v3/'), [
            'merchant_api_key' => $gateway->key('public_key'),
            'intent' => 'CYBERSOURCE',
            'mode' => 'payment',
            'currency' => 'PKR',
            'amount' => $checkout->amount * 100,
            'metadata' => ['source' => 'hosted', 'order_id' => $checkout->reference],
        ]));
        $tracker = $this->word($begun, 'data.tracker.token');
        $pass = $this->word($this->answer('Safepay pass', fn () => $this->signedIn($gateway)
            ->withBody('{}')->post($gateway->url('/client/passport/v1/token'))), 'data');

        if ($tracker === '' || $pass === '') {
            throw new GatewayProblem('Safepay start: the answer has no payment in it.');
        }
        $page = $gateway->live ? rtrim((string) config('gateways.safepay.live_page'), '/').'/embedded' : $gateway->url('/embedded');

        return ['reference' => $tracker, 'url' => $page.'?'.http_build_query([
            'environment' => $gateway->live ? 'production' : 'sandbox',
            'tracker' => $tracker,
            'tbt' => $pass,
            'source' => 'hosted',
            'redirect_url' => $backUrl,
            'cancel_url' => $backUrl,
        ])];
    }

    public function look(PaymentGateway $gateway, PlanCheckout $checkout): Found
    {
        $tracker = (string) $checkout->gateway_reference;
        if ($tracker === '') {
            // It broke off before the payer got a page, so nothing can be paid.
            return new Found(Found::FAILED);
        }
        $data = $this->answer('Safepay check', fn () => $this->signedIn($gateway)
            ->get($gateway->url('/reporter/api/v1/payments/'.rawurlencode($tracker))));
        $order = data_get($data, 'data.metadata.order_id');
        $state = $this->word($data, 'data.state');

        return new Found(
            state: match ($state) {
                'TRACKER_ENDED' => Found::PAID,
                'TRACKER_CANCELLED', 'TRACKER_EXPIRED', 'TRACKER_VOIDED', 'TRACKER_REVERSED' => Found::FAILED,
                'TRACKER_REFUNDED', 'TRACKER_PARTIAL_REFUND', 'TRACKER_DISPUTED' => Found::CHANGED,
                default => Found::OPEN,
            },
            // The answer has to be about this very payment, not only about this order.
            reference: $this->word($data, 'data.token') === $tracker
                ? (is_array($order) ? $this->word($order, 'value') : $this->word($data, 'data.metadata.order_id'))
                : '',
            paisa: (int) $this->word($data, 'data.charge.amount.amount'),
            currency: $this->word($data, 'data.charge.amount.currency'),
            receipt: $tracker,
        );
    }

    public function heard(PaymentGateway $gateway, Request $request): ?string
    {
        $secret = $gateway->key('webhook_secret');
        $given = strtolower((string) $request->header('X-SFPY-SIGNATURE'));
        if ($secret === '' || ! hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $given)) {
            throw new GatewayProblem('Safepay news: wrong signature.');
        }
        $news = json_decode($request->getContent(), true);
        $tracker = is_array($news) && $this->word($news, 'type') === 'payment.succeeded' ? $this->word($news, 'data.tracker') : '';

        return $tracker === '' ? null : $tracker;
    }

    private function signedIn(PaymentGateway $gateway): PendingRequest
    {
        return $this->http()->withHeaders(['X-SFPY-MERCHANT-SECRET' => $gateway->key('secret_key')]);
    }
}
