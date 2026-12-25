<?php

namespace App\Jobs;

use App\Mail\AdmissionUpdate;
use App\Models\AttendanceAlertLog;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AttendanceAlertRaised;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AlertText;
use App\Services\Attendance\AttendanceSettings;
use App\Services\AttendanceAlertMessenger;
use App\Support\Homepage\PublicTenant;
use App\Support\WhatsApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Tells the parents of one alert on every channel the madrasa switched on.
 * "Sent" means the provider accepted the message, never that it was read. A
 * channel that already accepted it is not used again when the job runs twice.
 */
class DeliverAttendanceAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1800];

    public function __construct(private readonly int $tenantId, private readonly int $logId) {}

    public function handle(AttendanceAlertMessenger $messenger): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant !== null) {
            PublicTenant::run($tenant, fn () => $this->deliver($tenant, $messenger));
        }
    }

    private function deliver(Tenant $tenant, AttendanceAlertMessenger $messenger): void
    {
        $log = AttendanceAlertLog::query()->whereKey($this->logId)->where('status', 'pending')->first();
        if ($log === null) {
            return;
        }
        $settings = app(AlertSettings::class)->all();
        $student = Student::query()->where('status', 'active')->with([
            'guardians' => fn ($query) => $query->where('can_receive_attendance_alerts', true)->orderByDesc('is_primary')->orderBy('id'),
        ])->find($log->student_id);
        $reason = match (true) {
            ! $settings['enabled'] => 'switched_off',
            ! $tenant->isWritable() => 'madrasa_closed',
            $student === null || $student->guardians->isEmpty() => 'no_guardian',
            default => null,
        };
        $channels = array_values(array_filter(AlertSettings::CHANNELS, fn (string $channel): bool => $settings[$channel.'_enabled']));
        if ($reason !== null || $student === null || $channels === []) {
            $log->update(['status' => 'skipped', 'delivery_results' => ['reason' => $reason ?? 'no_channel']]);

            return;
        }

        $locale = (string) ($tenant->default_locale ?: config('app.locale'));
        $text = AlertText::message($log->alert_type, $student->name, $log->alert_date->toDateString(),
            app(AttendanceSettings::class)->name($log->session), $log->occurrences, $settings['lookback_days'], $locale);
        $log->increment('attempts');
        $results = array_filter($log->delivery_results ?? [], is_array(...));
        $busy = null;

        foreach ($channels as $channel) {
            if ($results[$channel]['ok'] ?? false) {
                continue;
            }
            try {
                $results[$channel] = [...$this->tell($channel, $tenant, $student, $log, $text, $locale, $settings['lookback_days'], $messenger), 'at' => now()->toIso8601String()];
            } catch (ConnectionException) {
                $results[$channel] = ['ok' => false, 'detail' => 'not_reached', 'at' => now()->toIso8601String()];
            }
            // Busy or broken for the moment: the queue tries this channel again later.
            if (! $results[$channel]['ok'] && preg_match('/not_reached|HTTP (?:429|5\d\d)/', $results[$channel]['detail']) === 1) {
                $busy = $results[$channel]['detail'];
            }
        }

        $accepted = count(array_filter($results, fn (array $result): bool => $result['ok']));
        // Kept before trying again, so what went out is not sent twice.
        $log->update(['delivery_results' => $results, 'sent_at' => $accepted > 0 ? ($log->sent_at ?? now()) : null]);
        // Without a real queue nobody comes back later, and the person saving attendance must not get the error.
        if ($busy !== null && $this->job !== null && ! $this->job instanceof SyncJob && $this->attempts() < $this->tries) {
            throw new RuntimeException("A message provider was not available: {$busy}");
        }
        $log->update(['status' => self::outcome($results)]);
    }

    /** @return array{ok: bool, detail: string} */
    private function tell(string $channel, Tenant $tenant, Student $student, AttendanceAlertLog $log, string $text, string $locale, int $days, AttendanceAlertMessenger $messenger): array
    {
        if (! AlertSettings::ready($channel)) {
            return ['ok' => false, 'detail' => 'not_set_up'];
        }
        if ($channel === 'app') {
            return $this->tellInApp($tenant, $student, $log, $text, $locale);
        }
        if ($channel === 'email') {
            $guardian = $student->guardians->first(fn (StudentGuardian $guardian): bool => filter_var($guardian->email, FILTER_VALIDATE_EMAIL) !== false);
            if ($guardian === null) {
                return ['ok' => false, 'detail' => 'no_contact'];
            }
            try {
                Mail::to((string) $guardian->email)->send(new AdmissionUpdate($tenant->name, AlertText::title($log->alert_type, $locale), $text));
            } catch (Throwable $exception) {
                report($exception);

                return ['ok' => false, 'detail' => 'not_reached'];
            }

            return ['ok' => true, 'detail' => 'accepted'];
        }

        $phone = $this->phone($student->guardians, $channel);
        if ($phone === null) {
            return ['ok' => false, 'detail' => 'no_contact'];
        }

        return $channel === 'whatsapp'
            ? $messenger->sendWhatsApp('+'.$phone['number'], [
                $phone['name'], $student->name, AlertText::status($log->alert_type, $log->occurrences, $locale),
                app(AttendanceSettings::class)->name($log->session), $log->alert_date->toDateString(), (string) $log->occurrences, (string) $days,
            ])
            : $messenger->sendSms('+'.$phone['number'], "{$tenant->name}: {$text}");
    }

    /** @return array{ok: bool, detail: string} */
    private function tellInApp(Tenant $tenant, Student $student, AttendanceAlertLog $log, string $text, string $locale): array
    {
        $parents = User::query()->whereKey($student->guardians->pluck('user_id')->filter()->unique()->all())->where('is_active', true)
            ->whereHas('tenants', fn ($query) => $query->whereKey($tenant->id)->whereNull('tenant_user.suspended_at'))->get();
        if ($parents->isEmpty()) {
            return ['ok' => false, 'detail' => 'no_account'];
        }
        foreach ($parents as $parent) {
            $parent->notify(new AttendanceAlertRaised($tenant->id, AlertText::title($log->alert_type, $locale), $text,
                "/parent/children/{$student->id}", (string) __('Open', [], $locale), $student->id));
        }

        return ['ok' => true, 'detail' => 'saved'];
    }

    /**
     * The first guardian who agreed to alerts and has a number that can be messaged.
     *
     * @param  Collection<int, StudentGuardian>  $guardians
     * @return array{number: string, name: string}|null
     */
    private function phone(Collection $guardians, string $channel): ?array
    {
        foreach ($guardians as $guardian) {
            $number = ($channel === 'whatsapp' ? WhatsApp::number($guardian->whatsapp_number) : null) ?? WhatsApp::number($guardian->phone);
            if ($number !== null) {
                return ['number' => $number, 'name' => (string) ($guardian->name ?: __('Parent'))];
            }
        }

        return null;
    }

    /** @param array<string, array{ok: bool, detail: string}> $results */
    private static function outcome(array $results): string
    {
        $accepted = count(array_filter($results, fn (array $result): bool => $result['ok']));

        return match (true) {
            $accepted === count($results) => 'sent',
            $accepted > 0 => 'partial',
            // Nobody to tell is not a fault of the provider.
            array_diff(array_column($results, 'detail'), ['no_contact', 'no_account']) === [] => 'skipped',
            default => 'failed',
        };
    }

    public function failed(?Throwable $exception): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        PublicTenant::run($tenant, function (): void {
            $log = AttendanceAlertLog::query()->whereKey($this->logId)->where('status', 'pending')->first();
            $results = array_filter($log->delivery_results ?? [], is_array(...));
            $log?->update(['status' => $results === [] ? 'failed' : self::outcome($results)]);
        });
    }
}
