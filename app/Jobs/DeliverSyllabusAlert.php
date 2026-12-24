<?php

namespace App\Jobs;

use App\Models\SyllabusAlert;
use App\Models\Tenant;
use App\Services\AttendanceAlertMessenger;
use App\Support\Homepage\PublicTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;
use Throwable;

/**
 * Hands one syllabus alert to WhatsApp or the SMS provider. "Sent" means the
 * provider accepted it, not that anyone has read it.
 */
class DeliverSyllabusAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1800];

    public function __construct(private readonly int $tenantId, private readonly int $alertId) {}

    public function handle(AttendanceAlertMessenger $provider): void
    {
        $madrasa = Tenant::query()->find($this->tenantId);
        if ($madrasa === null) {
            return;
        }

        PublicTenant::run($madrasa, function () use ($madrasa, $provider): void {
            $alert = SyllabusAlert::query()->with('user:id,phone')->whereKey($this->alertId)->where('delivery_status', 'queued')->first();
            if ($alert === null) {
                return;
            }
            $phone = (string) $alert->user?->phone;
            $reason = match (true) {
                ! $madrasa->isWritable() => 'madrasa_closed',
                ! self::ready((string) $alert->channel) => 'not_set_up',
                $phone === '' => 'no_phone',
                default => null,
            };
            if ($reason !== null) {
                $alert->update(['delivery_status' => 'skipped', 'delivery_detail' => $reason]);

                return;
            }

            try {
                $answer = $alert->channel === 'whatsapp'
                    ? $provider->sendWhatsApp($phone, [$madrasa->name, $alert->message],
                        (string) config('services.whatsapp_cloud.syllabus_template'), (string) config('services.whatsapp_cloud.syllabus_language'))
                    : $provider->sendSms($phone, "{$madrasa->name}: {$alert->message}");
            } catch (ConnectionException) {
                // Nothing reached the provider. The queue tries again.
                throw new RuntimeException('The message provider could not be reached.');
            }
            // Busy or broken for the moment: the queue tries again later.
            if (! $answer['ok'] && preg_match('/HTTP (?:429|5\d\d)/', $answer['detail']) === 1) {
                throw new RuntimeException($answer['detail']);
            }
            $alert->update([
                'delivery_status' => $answer['ok'] ? 'sent' : 'failed',
                'delivery_detail' => mb_substr($answer['detail'], 0, 255),
                'sent_at' => $answer['ok'] ? now() : null,
            ]);
        });
    }

    /** Whether the server has what this channel needs. */
    public static function ready(string $channel): bool
    {
        return match ($channel) {
            'whatsapp' => filled(config('services.whatsapp_cloud.phone_number_id')) && filled(config('services.whatsapp_cloud.access_token'))
                && filled(config('services.whatsapp_cloud.syllabus_template')),
            'sms' => filled(config('services.twilio.account_sid')) && filled(config('services.twilio.auth_token')) && filled(config('services.twilio.sms_from')),
            default => false,
        };
    }

    public function failed(?Throwable $exception): void
    {
        $madrasa = Tenant::query()->find($this->tenantId);
        if ($madrasa !== null) {
            PublicTenant::run($madrasa, fn () => SyllabusAlert::query()->whereKey($this->alertId)->where('delivery_status', 'queued')
                ->update(['delivery_status' => 'failed', 'delivery_detail' => mb_substr($exception?->getMessage() ?? 'The message could not be sent.', 0, 255)]));
        }
    }
}
