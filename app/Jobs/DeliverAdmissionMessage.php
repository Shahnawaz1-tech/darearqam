<?php

namespace App\Jobs;

use App\Mail\AdmissionUpdate;
use App\Models\AdmissionMessage;
use App\Models\Tenant;
use App\Services\AttendanceAlertMessenger;
use App\Support\Homepage\PublicTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Hands one admission message to the mail server or provider. It is marked sent
 * only when that one has taken it.
 */
class DeliverAdmissionMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1800];

    public function __construct(private readonly int $tenantId, private readonly int $messageId) {}

    public function handle(AttendanceAlertMessenger $provider): void
    {
        $madrasa = Tenant::query()->find($this->tenantId);
        if ($madrasa === null) {
            return;
        }

        PublicTenant::run($madrasa, function () use ($madrasa, $provider): void {
            $message = AdmissionMessage::query()->whereKey($this->messageId)->where('status', 'queued')->first();
            if ($message === null) {
                return;
            }
            if (! $madrasa->isWritable()) {
                $message->update(['status' => 'skipped', 'error' => 'madrasa_closed']);

                return;
            }
            if (! self::ready($message->channel)) {
                $message->update(['status' => 'skipped', 'error' => 'not_set_up']);

                return;
            }
            $message->increment('attempts');

            try {
                $refused = $this->deliver($message, $madrasa, $provider);
            } catch (ConnectionException) {
                // Nothing reached the provider. The queue tries again.
                throw new RuntimeException('The message provider could not be reached.');
            }
            $message->update($refused === null
                ? ['status' => 'sent', 'sent_at' => now(), 'error' => null]
                : ['status' => 'failed', 'error' => mb_substr($refused, 0, 500)]);
        });
    }

    /** Whether the server has what this channel needs. */
    public static function ready(string $channel): bool
    {
        return match ($channel) {
            'email' => config('mail.default') !== 'log',
            'whatsapp' => filled(config('services.whatsapp_cloud.phone_number_id')) && filled(config('services.whatsapp_cloud.access_token'))
                && filled(config('services.whatsapp_cloud.admission_template')),
            'sms' => filled(config('services.twilio.account_sid')) && filled(config('services.twilio.auth_token')) && filled(config('services.twilio.sms_from')),
            default => false,
        };
    }

    public function failed(?Throwable $exception): void
    {
        $madrasa = Tenant::query()->find($this->tenantId);
        if ($madrasa !== null) {
            PublicTenant::run($madrasa, fn () => AdmissionMessage::query()->whereKey($this->messageId)->where('status', 'queued')
                ->update(['status' => 'failed', 'error' => mb_substr($exception?->getMessage() ?? 'The message could not be sent.', 0, 500)]));
        }
    }

    /** @return string|null Why it was refused, or null when it was taken. */
    private function deliver(AdmissionMessage $message, Tenant $madrasa, AttendanceAlertMessenger $provider): ?string
    {
        if ($message->channel === 'email') {
            Mail::to((string) $message->recipient)->send(new AdmissionUpdate($madrasa->name, (string) $message->subject, $message->body));

            return null;
        }
        $answer = $message->channel === 'whatsapp'
            ? $provider->sendWhatsApp((string) $message->recipient, [$madrasa->name, $message->body],
                (string) config('services.whatsapp_cloud.admission_template'), (string) config('services.whatsapp_cloud.admission_language'))
            : $provider->sendSms((string) $message->recipient, $message->body);

        // Busy or broken for the moment: the queue tries again later.
        if (! $answer['ok'] && preg_match('/HTTP (?:429|5\d\d)/', $answer['detail']) === 1) {
            throw new RuntimeException($answer['detail']);
        }

        return $answer['ok'] ? null : $answer['detail'];
    }
}
