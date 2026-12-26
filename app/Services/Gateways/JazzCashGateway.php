<?php

namespace App\Services\Gateways;

use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use Carbon\CarbonImmutable;

/**
 * JazzCash: wallet, voucher or card, on JazzCash's own page. Its guide is only
 * open to merchants, so this follows public programs that use it. The test
 * payment has to come through before a madrasa can pay with it.
 */
class JazzCashGateway implements GatewayDriver, OpensWithForm
{
    use TalksToGateway;

    private const VERSION = '1.1';

    public function keys(): array
    {
        return ['merchant_id' => true, 'password' => true, 'integrity_salt' => true];
    }

    public function start(PaymentGateway $gateway, PlanCheckout $checkout, string $backUrl, ?string $phone): array
    {
        // Nothing is asked beforehand: the form itself begins the payment.
        return ['url' => null, 'reference' => $checkout->reference];
    }

    public function form(PaymentGateway $gateway, PlanCheckout $checkout, string $backUrl): array
    {
        $begun = CarbonImmutable::now('Asia/Karachi');

        return ['url' => $gateway->url('/CustomerPortal/transactionmanagement/merchantform/'), 'fields' => $this->signed($gateway, [
            'pp_Version' => self::VERSION,
            'pp_TxnType' => '',
            'pp_Language' => 'EN',
            'pp_MerchantID' => $gateway->key('merchant_id'),
            'pp_SubMerchantID' => '',
            'pp_Password' => $gateway->key('password'),
            'pp_BankID' => '',
            'pp_ProductID' => '',
            'pp_TxnRefNo' => $checkout->reference,
            'pp_Amount' => (string) ($checkout->amount * 100),
            'pp_TxnCurrency' => 'PKR',
            'pp_TxnDateTime' => $begun->format('YmdHis'),
            'pp_BillReference' => $checkout->reference,
            'pp_Description' => 'Madrasa software plan',
            'pp_TxnExpiryDateTime' => $begun->addDay()->format('YmdHis'),
            'pp_ReturnURL' => $backUrl,
            'ppmpf_1' => '', 'ppmpf_2' => '', 'ppmpf_3' => '', 'ppmpf_4' => '', 'ppmpf_5' => '',
        ])];
    }

    public function look(PaymentGateway $gateway, PlanCheckout $checkout): Found
    {
        $data = $this->answer('JazzCash check', fn () => $this->http()->post($gateway->url('/ApplicationAPI/API/PaymentInquiry/Inquire'), $this->signed($gateway, [
            'pp_TxnRefNo' => $checkout->reference,
            'pp_MerchantID' => $gateway->key('merchant_id'),
            'pp_Password' => $gateway->key('password'),
            'pp_Version' => self::VERSION,
        ])));
        $named = $this->word($data, 'pp_TxnRefNo');
        $amount = $this->word($data, 'pp_Amount');

        return new Found(
            state: match (true) {
                // The question itself failed, so this says nothing about the payment.
                $this->word($data, 'pp_ResponseCode') !== '000' => Found::OPEN,
                $this->word($data, 'pp_Status') === 'Completed' => Found::PAID,
                in_array($this->word($data, 'pp_Status'), ['Failed', 'Dropped', 'Expired'], true) => Found::FAILED,
                in_array($this->word($data, 'pp_Status'), ['Reversed', 'Refunded'], true) => Found::CHANGED,
                default => Found::OPEN,
            },
            // JazzCash answers about the number it was asked for and may not repeat it.
            reference: $named === '' ? $checkout->reference : $named,
            // It may leave the amount out too. The payer cannot have changed it: it was part of our signature.
            paisa: $amount === '' ? null : (int) $amount,
            receipt: $this->word($data, 'pp_RetrievalReferenceNo') ?: $this->word($data, 'pp_RetreivalReferenceNo') ?: null,
        );
    }

    /**
     * The signature is made of every field with something in it, in the order of
     * their names, with the integrity salt in front and as the key.
     *
     * @param  array<string, string>  $fields
     * @return array<string, string>
     */
    private function signed(PaymentGateway $gateway, array $fields): array
    {
        $salt = $gateway->key('integrity_salt');
        $filled = array_filter($fields, fn (string $value): bool => $value !== '');
        ksort($filled);

        return [...$fields, 'pp_SecureHash' => strtoupper(hash_hmac('sha256', $salt.'&'.implode('&', $filled), $salt))];
    }
}
