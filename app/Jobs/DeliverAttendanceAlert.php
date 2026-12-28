<?php

namespace App\Jobs;

use App\Mail\AdmissionUpdate;
use App\Mail\AttendanceReportReady;
use App\Models\AttendanceAlertLog;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AttendanceAlertRaised;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AlertText;
use App\Services\Attendance\AttendanceNews;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\LeaveNews;
use App\Services\Attendance\ParentReports;
use App\Services\Attendance\Rate;
use App\Services\Attendance\SessionClock;
use App\Services\AttendanceAlertMessenger;
use App\Services\WhatsAppAccount;
use App\Services\WhatsAppNews;
use App\Support\Homepage\PublicTenant;
use App\Support\LocaleManager;
use App\Support\WhatsApp;
use Closure;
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
 * Tells the parents of one alert or one answer to a leave request, or sends them
 * one report, on every channel the madrasa switched on.
 * "Sent" means the provider accepted the message, never that it was read. A
 * channel that already accepted it is not used again when the job runs twice.
 *
 * @phpstan-type News array{title: string, text: string, url: string, own: string, category: 'attendance'|'leave'|'report', template: array{name: string, language: string}, whatsapp: \Closure(string): list<string>, file: (\Closure(): array{name: string, bytes: string})|null, sms: string, mail: Mailable}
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

        $leave = LeaveNews::ofLog($log);
        $made = [];
        $news = function (string $locale) use (&$made, $tenant, $student, $log, $report, $leave, $settings): array {
            return $made[$locale] ??= match (true) {
                $report !== null => $this->report($tenant, $student, $report, $locale),
                $leave !== null => $this->leave($tenant, $student, $log, $leave, $locale),
                default => $this->alert($tenant, $student, $log, $settings['lookback_days'], $locale),
            };
        };
        if ($log->attempts === 0 && $settings['app_enabled']) {
            $this->tellStudent($tenant, $student, $news);
        }
        $log->increment('attempts');
        $results = array_filter($log->delivery_results ?? [], is_array(...));
        $busy = null;

        foreach ($channels as $channel) {
            if ($results[$channel]['ok'] ?? false) {
                continue;
            }
            try {
                $results[$channel] = [...$this->tell($channel, $tenant, $student, $news, $messenger), 'at' => now()->toIso8601String()];
            } catch (ConnectionException) {
                $results[$channel] = ['ok' => false, 'detail' => 'not_reached', 'at' => now()->toIso8601String()];
            }
            // Busy or broken for the moment: the queue tries this channel again later.
            if (! $results[$channel]['ok'] && preg_match('/not_reached|HTTP (?:429|5\d\d)/', $results[$channel]['detail']) === 1) {
                $busy = $results[$channel]['detail'];
            }
        }

        $accepted = count(array_filter($results, fn (array $result): bool => $result['ok']));
        $id = $results['whatsapp']['id'] ?? null;
        // Kept before trying again, so what went out is not sent twice.
        $log->update([...($id === null || $id === $log->whatsapp_id ? [] : ['whatsapp_id' => $id, 'whatsapp_status' => 'sent', 'whatsapp_at' => now()]),
            'delivery_results' => $results, 'sent_at' => $accepted > 0 ? ($log->sent_at ?? now()) : null]);
        // Without a real queue nobody comes back later, and the person saving attendance must not get the error.
        if ($busy !== null && $this->job !== null && ! $this->job instanceof SyncJob && $this->attempts() < $this->tries) {
            throw new RuntimeException("A message provider was not available: {$busy}");
        }
        $log->update(['status' => self::outcome($results)]);
        $this->tellOfficeOfFailure($tenant, $results);
    }

    /** @return News */
    private function alert(Tenant $tenant, Student $student, AttendanceAlertLog $log, int $days, string $locale): array
    {
        $session = app(AttendanceSettings::class)->name($log->session, $locale);
        $date = AttendanceNews::day($log->alert_date->toDateString(), $locale);
        $type = $log->alert_type;
        $isToday = $log->alert_date->toDateString() === app(SessionClock::class)->today();
        ['title' => $title, 'text' => $text, 'day' => $day] = AlertText::family($type, $isToday, $student->name, $date, $session, $log->occurrences, $days, $locale);
        $class = (string) $student->class?->name;
        $section = (string) $student->section?->name;
        $whatsApp = app(WhatsAppAccount::class);
        $status = AlertText::status($type, $log->occurrences, $locale);
        // The template of the madrasa speaks of one day. What is about many days goes as a plain message where it can.
        $isPlain = $whatsApp->isOwn() && ($type === 'low' || ($type === 'consecutive' && $whatsApp->ready('notice')));

        return [
            'title' => $title, 'text' => $text, 'url' => "/parent/children/{$student->id}?view=attendance", 'own' => '/student/attendance', 'category' => 'attendance',
            'template' => $whatsApp->template($isPlain ? 'notice' : 'alert'), 'file' => null,
            'whatsapp' => fn (string $guardian): array => match (true) {
                $isPlain => [$tenant->name, $text],
                $whatsApp->isOwn() => [$student->name, $class, $section, $status, $date, $session, $tenant->name],
                default => [$guardian, $student->name, $status, $session, $date, (string) $log->occurrences, (string) $days],
            },
            'sms' => "{$tenant->name}: {$text}",
            'mail' => new AdmissionUpdate($tenant->name, $title, ($isToday ? AlertText::letter($day, $student->name, implode(' – ', array_filter([$class, $section])), $date, $session, $tenant->name, $locale) : null) ?? $text),
        ];
    }

    /** @return News */
    private function leave(Tenant $tenant, Student $student, AttendanceAlertLog $log, LeaveRequest $leave, string $locale): array
    {
        $title = LeaveNews::title($log->alert_type, $locale);
        $text = LeaveNews::text($leave, $student->name, $locale, $log->alert_type);

        return [
            'title' => $title, 'text' => $text, 'url' => "/parent/children/{$student->id}?view=attendance", 'own' => '/student/attendance', 'category' => 'leave',
            'template' => app(WhatsAppAccount::class)->template('notice'), 'file' => null,
            'whatsapp' => fn (): array => [$tenant->name, $text],
            'sms' => "{$tenant->name}: {$text}",
            'mail' => new AdmissionUpdate($tenant->name, $title, $text),
        ];
    }

    /**
     * @param  array{kind: 'week'|'month'|'year'|'custom', from: string, to: string}  $period
     * @return News
     */
    private function report(Tenant $tenant, Student $student, array $period, string $locale): array
    {
        $reports = app(ParentReports::class);
        $counts = $reports->counts([$student->id], $period)[$student->id] ?? [];
        $title = ParentReports::title($period['kind'], $locale);
        $text = $reports->text($student->name, $period, $counts, $locale);
        $link = $reports->link($student, $period['kind'], $period['from'], $period['to']);
        $asked = http_build_query(['kind' => $period['kind'], 'from' => $period['from'], ...($period['kind'] === 'custom' ? ['to' => $period['to']] : [])]);
        $whatsApp = app(WhatsAppAccount::class);

        return [
            'title' => $title, 'text' => $text, 'url' => "/parent/children/{$student->id}/attendance-report?{$asked}", 'own' => "/student/attendance-report?{$asked}", 'category' => 'report',
            'template' => $whatsApp->template('report'),
            'whatsapp' => fn (): array => [$tenant->name, "{$text} {$link}"],
            'file' => $whatsApp->sendsDocument() ? fn (): array => [
                'name' => ParentReports::fileName($student, $period), 'bytes' => $reports->withLocale($locale, fn (): string => $reports->file($student, $period)),
            ] : null,
            'sms' => "{$tenant->name}: {$text} {$link}",
            'mail' => (new AttendanceReportReady($tenant->name, $title, $reports->withLocale($locale, fn (): string => ParentReports::when($period)),
                $student->name, $student->class?->name, Rate::here($counts), $counts, $link))->locale($locale),
        ];
    }

    /**
     * In the app everyone reads their own language. What leaves the app is in that of the madrasa,
     * because a phone number says nothing about a language.
     *
     * @param  Closure(string): News  $newsIn
     * @return array{ok: bool, detail: string, id?: string}
     */
    private function tell(string $channel, Tenant $tenant, Student $student, Closure $newsIn, AttendanceAlertMessenger $messenger): array
    {
        $news = $newsIn(LocaleManager::of(null, $tenant));
        // Reports and answers need a WhatsApp template of their own.
        if ($channel === 'whatsapp' ? app(WhatsAppAccount::class)->credentials() === null || $news['template']['name'] === '' : ! AlertSettings::ready($channel)) {
            return ['ok' => false, 'detail' => 'not_set_up'];
        }
        if ($channel === 'app') {
            return $this->tellInApp($tenant, $student, $newsIn);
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
            ? $messenger->sendWhatsApp('+'.$phone['number'], $news['whatsapp']($phone['name']), ...array_values($news['template']), about: WhatsAppNews::about($tenant->id, $this->logId), file: $news['file'] === null ? null : $news['file']())
            : $messenger->sendSms('+'.$phone['number'], $news['sms']);
    }

    /**
     * @param  Closure(string): News  $newsIn
     * @return array{ok: bool, detail: string}
     */
    private function tellInApp(Tenant $tenant, Student $student, Closure $newsIn): array
    {
        $parents = User::query()->whereKey($student->guardians->pluck('user_id')->filter()->unique()->all())->where('is_active', true)
            ->whereHas('tenants', fn ($query) => $query->whereKey($tenant->id)->whereNull('tenant_user.suspended_at'))->get();
        if ($parents->isEmpty()) {
            return ['ok' => false, 'detail' => 'no_account'];
        }
        foreach ($parents as $parent) {
            $locale = LocaleManager::of($parent, $tenant);
            $news = $newsIn($locale);
            $parent->notify(new AttendanceAlertRaised($tenant->id, $news['title'], $news['text'],
                $news['url'], (string) __('Open', [], $locale), $student->id, $news['category']));
        }

        return ['ok' => true, 'detail' => 'saved'];
    }

    /**
     * The student hears the same in the app, where they have an account of their own.
     *
     * @param  Closure(string): News  $newsIn
     */
    private function tellStudent(Tenant $tenant, Student $student, Closure $newsIn): void
    {
        $user = $student->user_id === null ? null : User::query()->whereKey($student->user_id)->where('is_active', true)
            ->whereHas('tenants', fn ($query) => $query->whereKey($tenant->id)->whereNull('tenant_user.suspended_at'))->first();
        if ($user === null) {
            return;
        }
        $locale = LocaleManager::of($user, $tenant);
        $news = $newsIn($locale);
        $user->notify(new AttendanceAlertRaised($tenant->id, $news['title'], $news['text'], $news['own'], (string) __('Open', [], $locale), $student->id, $news['category']));
    }

    /** @param array<string, mixed> $results */
    private function tellOfficeOfFailure(Tenant $tenant, array $results): void
    {
        $whatsApp = $results['whatsapp'] ?? null;
        if (is_array($whatsApp) && ! $whatsApp['ok'] && $whatsApp['detail'] !== 'no_contact') {
            app(AttendanceNews::class)->whatsAppFailed($tenant);
        }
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
        PublicTenant::run($tenant, function () use ($tenant): void {
            $log = AttendanceAlertLog::query()->whereKey($this->logId)->where('status', 'pending')->first();
            $results = array_filter($log->delivery_results ?? [], is_array(...));
            $log?->update(['status' => $results === [] ? 'failed' : self::outcome($results)]);
            $this->tellOfficeOfFailure($tenant, $results);
        });
    }
}
