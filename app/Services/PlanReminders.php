<?php

namespace App\Services;

use App\Http\Controllers\Platform\OverviewController;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanReminderNotification;
use App\Tenancy\PlatformDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the owners of a madrasa by email, in good time, that its trial or plan ends, that it
 * has ended, that an invoice is late, and that the room for files is nearly used up. It changes nothing else. What was told stands in the
 * platform's own log, and the same thing is never told twice: a new last day begins anew.
 */
class PlanReminders
{
    /** What is told so many days before the last day. A night that was missed is made up for. */
    private const BEFORE = [1 => 'reminded_day', 7 => 'reminded_week', 30 => 'reminded_month'];

    private const ENDED = 'reminded_ended';

    private const READ_ONLY = 'reminded_read_only';

    private const INVOICE = 'reminded_invoice';

    private const STORAGE = 'reminded_storage';

    /** Only what is news: a madrasa that ended long ago is left in peace. */
    private const NEWS_DAYS = 14;

    public function __construct(private readonly MadrasaStorage $storage) {}

    /** @return int how many reminders were sent */
    public function send(): int
    {
        $sent = 0;
        // Wide enough for every time zone; each madrasa's own calendar decides below.
        $far = CarbonImmutable::now(OverviewController::TIMEZONE)->addDays((int) max(array_keys(self::BEFORE)) + 1)->toDateString();

        Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->whereNotNull('access_ends_on')->whereDate('access_ends_on', '<=', $far)
            ->with('lastSubscription')->lazyById(100)
            ->each(function (Tenant $madrasa) use (&$sent): void {
                $sent += $this->safely(fn (): bool => $this->aboutPlan($madrasa));
            });

        $today = CarbonImmutable::now(OverviewController::TIMEZONE);
        PlanInvoice::query()->late($today->toDateString())->whereDate('due_on', '>=', $today->subDays(self::NEWS_DAYS)->toDateString())
            ->whereHas('madrasa', fn (Builder $madrasa) => $madrasa->where('status', Tenant::STATUS_ACTIVE))
            // They say it is paid, and it is our turn to look.
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments->where('state', PlanPayment::WAITING))
            ->withPaid()->with('madrasa')->lazyById(100)
            ->each(function (PlanInvoice $invoice) use (&$sent): void {
                $sent += $this->safely(fn (): bool => $this->aboutInvoice($invoice));
            });

        Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->where('storage_bytes', '>', 0)->with('plan')->lazyById(100)
            ->each(function (Tenant $madrasa) use (&$sent): void {
                $sent += $this->safely(fn (): bool => $this->aboutStorage($madrasa));
            });

        return $sent;
    }

    private function aboutPlan(Tenant $madrasa): bool
    {
        $what = $this->due($madrasa);
        if ($what === null || $madrasa->access_ends_on === null) {
            return false;
        }

        $endsOn = $madrasa->access_ends_on->toDateString();

        return $this->tell($madrasa, $what, $endsOn, new PlanReminderNotification(
            $what, $madrasa->name, $madrasa->is_trial, $endsOn, $madrasa->graceEndsOn()?->addDay()->toDateString(),
        ));
    }

    private function aboutInvoice(PlanInvoice $invoice): bool
    {
        $madrasa = $invoice->madrasa;

        return $madrasa !== null && $this->tell($madrasa, self::INVOICE, $invoice->number(), new PlanReminderNotification(
            self::INVOICE, $madrasa->name, endsOn: $invoice->due_on->toDateString(),
            number: $invoice->number(), amount: $invoice->amount - (int) $invoice->getAttribute('paid'),
        ));
    }

    /** Once a month at most, for as long as it stays that full. */
    private function aboutStorage(Tenant $madrasa): bool
    {
        [$used, $limit] = [$this->storage->used($madrasa), $this->storage->limit($madrasa)];
        if ($limit === null || $used < $limit * PlanLimits::NEARLY_FULL || ! $madrasa->isWritable()) {
            return false;
        }

        return $this->tell($madrasa, self::STORAGE, round($used / $limit * 100).'%', new PlanReminderNotification(
            self::STORAGE, $madrasa->name, used: MadrasaStorage::gigabytes($used), limit: MadrasaStorage::gigabytes($limit),
        ), notSince: CarbonImmutable::now()->subMonth());
    }

    /** What its owners should know today, or null. */
    private function due(Tenant $madrasa): ?string
    {
        // Whoever cancelled was told the last day then, and does not want to renew.
        if ($madrasa->lastSubscription?->state === Subscription::CANCELLED) {
            return null;
        }

        $left = $madrasa->daysLeft();
        $state = $madrasa->accessState();

        return match (true) {
            $left === null => null,
            $state === Tenant::ACCESS_GRACE => self::ENDED,
            $state === Tenant::ACCESS_READ_ONLY => CarbonImmutable::parse($madrasa->today())->subDays(self::NEWS_DAYS)->lessThanOrEqualTo(CarbonImmutable::parse((string) $madrasa->graceEndsOn()?->toDateString()))
                ? self::READ_ONLY : null,
            $left <= 1 => self::BEFORE[1],
            $left <= 7 => self::BEFORE[7],
            // A month ahead only where a whole year is paid at once. Who pays monthly would hear it all the time.
            $left <= 30 && $madrasa->lastSubscription?->billing === Subscription::YEARLY => self::BEFORE[30],
            default => null,
        };
    }

    /**
     * Written down under a lock, so that two runs at once cannot tell it twice. When the emails
     * cannot be handed over it is not written down either, and the next morning tries again.
     *
     * @param  CarbonImmutable|null  $notSince  Tell it again if the last time was before this. Null: never again about the same.
     */
    private function tell(Tenant $madrasa, string $what, string $about, PlanReminderNotification $reminder, ?CarbonImmutable $notSince = null): bool
    {
        /** @var Collection<int, User> $owners */
        $owners = $madrasa->owners()->filter(fn (User $owner): bool => $owner->getAttribute('is_active') && $owner->pivot->suspended_at === null)->values();
        if ($owners->isEmpty()) {
            return false;
        }

        return PlatformDatabase::connection()->transaction(function () use ($madrasa, $what, $about, $owners, $reminder, $notSince): bool {
            Tenant::query()->whereKey($madrasa->id)->lockForUpdate()->first();
            $told = PlatformAuditLog::query()->where('tenant_id', $madrasa->id)->where('action', $what);
            if (($notSince === null ? $told->where('note', $about) : $told->where('created_at', '>', $notSince))->exists()) {
                return false;
            }
            PlatformAuditLog::record(null, $what, $about, madrasa: $madrasa);
            Notification::send($owners, $reminder);

            return true;
        });
    }

    /**
     * One madrasa with a problem must not keep the news from the others.
     *
     * @param  callable(): bool  $work
     */
    private function safely(callable $work): int
    {
        try {
            return (int) $work();
        } catch (Throwable $exception) {
            report($exception);

            return 0;
        }
    }
}
