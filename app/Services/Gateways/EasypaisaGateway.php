<?php

namespace App\Services\Gateways;

use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;

/**
 * Easypaisa: the payer writes the number of the wallet here and agrees in the
 * Easypaisa app. Its guide is only open to merchants, so this follows public
 * programs that use it. The test payment has to come through before a madrasa
 * can pay with it.
 */
class EasypaisaGateway implements GatewayDriver
{
    use TalksToGateway;

    private const PATH = '/easypay-service/rest/v4/';

    /** The answer can wait until the payer has agreed on the phone. */
    private const PATIENCE = 45;

    public function keys(): array
    {
        return ['store_id' => true, 'account_number' => true, 'username' => true, 'password' => true];
    }

    public function start(PaymentGateway $gateway, PlanCheckout $checkout, string $backUrl, ?string $phone): array
    {
        $begun = ['url' => null, 'reference' => $checkout->reference];

        try {
            $response = $this->signedIn($gateway, self::PATIENCE)->post($gateway->url(self::PATH.'initiate-ma-transaction'), [
                'orderId' => $checkout->reference,
                'storeId' => $gateway->key('store_id'),
                'transactionAmount' => number_format($checkout->amount, 2, '.', ''),
                'transactionType' => 'MA',
                'mobileAccountNo' => (string) $phone,
                'emailAddress' => (string) $checkout->starter?->email,
            ]);
        } catch (ConnectionException) {
            // The question may have reached the phone all the same, so this stays open and is asked about.
            return $begun;
        }
        // Without a clear no, the payer may still agree.
        if ($response->serverError() || $this->word((array) $response->json(), 'responseCode') === '0000') {
            return $begun;
        }

        throw new GatewayProblem('Easypaisa start: HTTP '.$response->status().', code '.mb_substr($this->word((array) $response->json(), 'responseCode'), 0, 10).'.');
    }

    public function look(PaymentGateway $gateway, PlanCheckout $checkout): Found
    {
        $data = $this->answer('Easypaisa check', fn () => $this->signedIn($gateway)->post($gateway->url(self::PATH.'inquire-transaction'), [
            'orderId' => $checkout->reference,
            'storeId' => $gateway->key('store_id'),
            'accountNum' => $gateway->key('account_number'),
        ]));

        return new Found(
            state: match (strtoupper($this->word($data, 'transactionStatus'))) {
                'PAID' => Found::PAID,
                'FAILED', 'BLOCKED', 'EXPIRED' => Found::FAILED,
                'REVERSED' => Found::CHANGED,
                default => Found::OPEN,
            },
            reference: $this->word($data, 'storeId') === $gateway->key('store_id') ? $this->word($data, 'orderId') : '',
            paisa: (int) round((float) $this->word($data, 'transactionAmount') * 100),
            receipt: $this->word($data, 'transactionId') ?: null,
        );
    }

    private function signedIn(PaymentGateway $gateway, int $seconds = 8): PendingRequest
    {
        return $this->http($seconds)->withHeaders([
            'Credentials' => base64_encode($gateway->key('username').':'.$gateway->key('password')),
        ]);
    }
}
