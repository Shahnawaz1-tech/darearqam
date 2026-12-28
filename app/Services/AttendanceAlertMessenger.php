<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Hands one message to WhatsApp or the SMS provider and says what they answered. */
class AttendanceAlertMessenger
{
    /**
     * @param  array<int, string>  $parameters
     * @param  string|null  $about  Comes back with the news about the delivery.
     * @param  array{name: string, bytes: string}|null  $file  A PDF for on top of the message.
     * @return array{ok:bool, detail:string, id?: string}
     */
    public function sendWhatsApp(string $number, array $parameters, ?string $template = null, ?string $language = null, ?string $about = null, ?array $file = null): array
    {
        $whatsApp = app(WhatsAppAccount::class);
        $account = $whatsApp->credentials();
        if ($account === null) {
            return ['ok' => false, 'detail' => 'WhatsApp Cloud API credentials are not configured.'];
        }
        $default = $whatsApp->template('alert');
        $components = [[
            'type' => 'body',
            // WhatsApp refuses a text with line breaks or many spaces in a row.
            'parameters' => array_map(fn (string $value): array => ['type' => 'text', 'text' => trim((string) preg_replace('/\s+/u', ' ', $value)) ?: '—'], $parameters),
        ]];

        if ($file !== null) {
            $upload = Http::withToken($account['access_token'])->acceptJson()->timeout(30)
                ->attach('file', $file['bytes'], $file['name'], ['Content-Type' => 'application/pdf'])
                ->post(WhatsAppAccount::address($account['phone_number_id'].'/media'), ['messaging_product' => 'whatsapp', 'type' => 'application/pdf']);
            if (! $upload->successful() || ! is_string($upload->json('id'))) {
                return ['ok' => false, 'detail' => self::refusal($upload)];
            }
            array_unshift($components, ['type' => 'header', 'parameters' => [['type' => 'document', 'document' => ['id' => $upload->json('id'), 'filename' => $file['name']]]]]);
        }

        $response = Http::withToken($account['access_token'])
            ->acceptJson()
            ->timeout(15)
            ->post(WhatsAppAccount::address($account['phone_number_id'].'/messages'), [
                'messaging_product' => 'whatsapp',
                'to' => $this->toE164($number),
                'type' => 'template',
                'template' => [
                    'name' => $template ?? $default['name'],
                    'language' => ['code' => $language ?? $default['language']],
                    'components' => $components,
                ],
                ...($about === null ? [] : ['biz_opaque_callback_data' => $about]),
            ]);
        if (! $response->successful()) {
            return ['ok' => false, 'detail' => self::refusal($response)];
        }
        $id = $response->json('messages.0.id');

        return ['ok' => true, 'detail' => 'Accepted by WhatsApp Cloud API.', ...(is_string($id) ? ['id' => $id] : [])];
    }

    /** The code tells the office what to look for in the help of Meta. The message of Meta can hold the number, so it stays out. */
    private static function refusal(Response $response): string
    {
        $code = $response->json('error.code');

        return 'WhatsApp API returned HTTP '.$response->status().(is_int($code) ? " (code {$code})" : '').'.';
    }

    /** @return array{ok:bool, detail:string} */
    public function sendSms(string $number, string $message): array
    {
        $sid = config('services.twilio.account_sid');
        $token = config('services.twilio.auth_token');
        $from = config('services.twilio.sms_from');
        if (! filled($sid) || ! filled($token) || ! filled($from)) {
            return ['ok' => false, 'detail' => 'Twilio SMS credentials are not configured.'];
        }

        $response = Http::asForm()
            ->withBasicAuth($sid, $token)
            ->acceptJson()
            ->timeout(15)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'From' => $from,
                'To' => $this->toE164($number),
                'Body' => $message,
            ]);

        return $response->successful()
            ? ['ok' => true, 'detail' => 'Accepted by Twilio.']
            : ['ok' => false, 'detail' => 'Twilio returned HTTP '.$response->status().'.'];
    }

    private function toE164(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        if (str_starts_with($digits, '03') && strlen($digits) === 11) {
            $digits = '92'.substr($digits, 1);
        } elseif (str_starts_with($digits, '3') && strlen($digits) === 10) {
            $digits = '92'.$digits;
        }

        return '+'.$digits;
    }
}
