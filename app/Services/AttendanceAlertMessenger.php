<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/** Hands one message to WhatsApp or the SMS provider and says what they answered. */
class AttendanceAlertMessenger
{
    /** @param array<int, string> $parameters
     * @return array{ok:bool, detail:string}
     */
    public function sendWhatsApp(string $number, array $parameters, ?string $template = null, ?string $language = null): array
    {
        $phoneNumberId = config('services.whatsapp_cloud.phone_number_id');
        $token = config('services.whatsapp_cloud.access_token');
        if (! filled($phoneNumberId) || ! filled($token)) {
            return ['ok' => false, 'detail' => 'WhatsApp Cloud API credentials are not configured.'];
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(15)
            ->post('https://graph.facebook.com/'.config('services.whatsapp_cloud.api_version').'/'.$phoneNumberId.'/messages', [
                'messaging_product' => 'whatsapp',
                'to' => $this->toE164($number),
                'type' => 'template',
                'template' => [
                    'name' => $template ?? config('services.whatsapp_cloud.template'),
                    'language' => ['code' => $language ?? config('services.whatsapp_cloud.language')],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn (string $value): array => ['type' => 'text', 'text' => $value], $parameters),
                    ]],
                ],
            ]);

        return $response->successful()
            ? ['ok' => true, 'detail' => 'Accepted by WhatsApp Cloud API.']
            : ['ok' => false, 'detail' => 'WhatsApp API returned HTTP '.$response->status().'.'];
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
