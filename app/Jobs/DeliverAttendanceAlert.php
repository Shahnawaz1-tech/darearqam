<?php

namespace App\Jobs;

use App\Mail\AdmissionUpdate;
use App\Mail\AttendanceReportReady;
use App\Models\AttendanceAlertLog;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AttendanceAlertRaised;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AlertText;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\ParentReports;
use App\Services\Attendance\Rate;
use App\Services\AttendanceAlertMessenger;
use App\Support\Homepage\PublicTenant;
use App\Support\WhatsApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Tells the parents of one alert, or sends them one report, on every channel the
 * madrasa switched on.
 * "Sent" means the provider accepted the message, never that it was read. A
 * channel that already accepted it is not used again when the job runs twice.
 *
 * @phpstan-type News array{title: string, text: string, url: string, template: string, language: string, whatsapp: \Closure(string): list<string>, sms: string, mail: Mailable}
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
        $report = ParentReports::ofLog($log);
        $student = Student::query()->where('status', 'active')->with([
            'guardians' => fn ($query) => $query->where('can_receive_attendance_alerts', true)->orderByDesc('is_primary')->orderBy('id'),
        ])->find($log->student_id);
        $reason = match (true) {
            // The switch is for alerts; a report is sent by hand or has its own.
            ! $settings['enabled'] && $report === null => 'switched_off',
            ! $tenant->isWritable() => 'madrasa_closed',
            $student === null || $student->guardians->isEmpty() => 'no_guardian',
            default => null,
        };
        $channels = app(AlertSettings::class)->channels();
        if ($reason !== null || $student === null || $channels === []) {
            $log->update(['status' => 'skipped', 'delivery_results' => ['reason' => $reason ?? 'no_channel']]);

            return;
        }

        $locale = (string) ($tenant->default_locale ?: config('app.locale'));
        $news = $report === null ? $this->alert($tenant, $student, $log, $settings['lookback_days'], $locale) : $this->report($tenant, $student, $report, $locale);
        $log->increment('attempts');
        $results = array_filter($log->delivery_results ?? [], is_array(...));
        $busy = null;

        foreach ($channels as $channel) {
            if ($results[$channel]['ok'] ?? false) {
                continue;
            }
            try {
                $results[$channel] = [...$this->tell($channel, $tenant, $student, $news, $locale, $messenger), 'at' => now()->toIso8601String()];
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

    /** @return News */
    private function alert(Tenant $tenant, Student $student, AttendanceAlertLog $log, int $days, string $locale): array
    {
        $session = app(AttendanceSettings::class)->name($log->session);
        $date = $log->alert_date->toDateString();
        $title = AlertText::title($log->alert_type, $locale);
        $text = AlertText::message($log->alert_type, $student->name, $date, $session, $log->occurrences, $days, $locale);

        return [
            'title' => $title, 'text' => $text, 'url' => "/parent/children/{$student->id}",
            'template' => (string) config('services.whatsapp_cloud.template'), 'language' => (string) config('services.whatsapp_cloud.language'),
            'whatsapp' => fn (string $guardian): array => [
                $guardian, $student->name, AlertText::status($log->alert_type, $log->occurrences, $locale), $session, $date, (string) $log->occurrences, (string) $days,
            ],
            'sms' => "{$tenant->name}: {$text}",
            'mail' => new AdmissionUpdate($tenant->name, $title, $text),
        ];
    }

    /**
     * @param  array{kind: 'week'|'month', from: string, to: string}  $period
     * @return News
     */
    private function report(Tenant $tenant, Student $student, array $period, string $locale): array
    {
        $reports = app(ParentReports::class);
        $counts = $reports->counts([$student->id], $period)[$student->id] ?? [];
        $title = ParentReports::title($period['kind'], $locale);
        $text = $reports->text($student->name, $period, $counts, $locale);
        $link = $reports->link($student, $period['kind'], $period['from']);

        return [
            'title' => $title, 'text' => $text, 'url' => "/parent/children/{$student->id}/attendance-report?kind={$period['kind']}&from={$period['from']}",
            'template' => (string) config('services.whatsapp_cloud.report_template'), 'language' => (string) config('services.whatsapp_cloud.report_language'),
            'whatsapp' => fn (): array => [$tenant->name, "{$text} {$link}"],
            'sms' => "{$tenant->name}: {$text} {$link}",
            'mail' => (new AttendanceReportReady($tenant->name, $title, $reports->withLocale($locale, fn (): string => ParentReports::when($period)),
                $student->name, $student->class?->name, Rate::here($counts), $counts, $link))->locale($locale),
        ];
    }

    /**
     * @param  News  $news
     * @return array{ok: bool, detail: string}
     */
    private function tell(string $channel, Tenant $tenant, Student $student, array $news, string $locale, AttendanceAlertMessenger $messenger): array
    {
        // Reports need a WhatsApp template of their own.
        if (! AlertSettings::ready($channel) || ($channel === 'whatsapp' && $news['template'] === '')) {
            return ['ok' => false, 'detail' => 'not_set_up'];
        }
        if ($channel === 'app') {
            return $this->tellInApp($tenant, $student, $news, $locale);
        }
        if ($channel === 'email') {
            $guardian = $student->guardians->first(fn (StudentGuardian $guardian): bool => filter_var($guardian->email, FILTER_VALIDATE_EMAIL) !== false);
            if ($guardian === null) {
                return ['ok' => false, 'detail' => 'no_contact'];
            }
            try {
                Mail::to((string) $guardian->email)->send($news['mail']);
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
            ? $messenger->sendWhatsApp('+'.$phone['number'], $news['whatsapp']($phone['name']), $news['template'], $news['language'])
            : $messenger->sendSms('+'.$phone['number'], $news['sms']);
    }

    /**
     * @param  News  $news
     * @return array{ok: bool, detail: string}
     */
    private function tellInApp(Tenant $tenant, Student $student, array $news, string $locale): array
    {
        $parents = User::query()->whereKey($student->guardians->pluck('user_id')->filter()->unique()->all())->where('is_active', true)
            ->whereHas('tenants', fn ($query) => $query->whereKey($tenant->id)->whereNull('tenant_user.suspended_at'))->get();
        if ($parents->isEmpty()) {
            return ['ok' => false, 'detail' => 'no_account'];
        }
        foreach ($parents as $parent) {
            $parent->notify(new AttendanceAlertRaised($tenant->id, $news['title'], $news['text'],
                $news['url'], (string) __('Open', [], $locale), $student->id));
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
