<?php

namespace App\Services\Attendance;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AttendanceAlertRaised;
use App\Support\LocaleManager;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * News about attendance and leave inside the app: whom it goes to, in the
 * language of each person. News that does not get through never stops the work
 * that caused it.
 *
 * @phpstan-type Words array{title: string, text: string, url: string, action?: string}
 */
class AttendanceNews
{
    /**
     * The owner and admins, and the branch admins of a branch.
     *
     * @return Collection<int, User>
     */
    public function office(Tenant $tenant, ?int $branchId): Collection
    {
        $office = $tenant->users()->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN])->wherePivotNull('suspended_at')->get();

        return $branchId === null ? $office : $office->concat($tenant->users()->wherePivot('role', Tenant::ROLE_BRANCH_ADMIN)
            ->wherePivot('branch_id', $branchId)->wherePivotNull('suspended_at')->get());
    }

    /**
     * @param  iterable<int, User>  $people
     * @param  'attendance'|'reminder'|'leave'|'report'|'whatsapp'  $category
     * @param  Closure(string, User): Words  $words  Gets the language of the person.
     * @return int How many were told.
     */
    public function tell(Tenant $tenant, iterable $people, string $category, Closure $words, ?int $studentId = null): int
    {
        $told = 0;
        foreach ($people as $person) {
            $locale = LocaleManager::of($person, $tenant);
            $news = $words($locale, $person);
            try {
                $person->notify(new AttendanceAlertRaised($tenant->id, $news['title'], $news['text'], $news['url'],
                    $news['action'] ?? (string) __('Open', [], $locale), $studentId, $category));
                $told++;
            } catch (Throwable $exception) {
                logger()->warning('Could not notify somebody about attendance.', [
                    'tenant_id' => $tenant->id, 'notification_user_id' => $person->id, 'category' => $category, 'error' => $exception->getMessage(),
                ]);
            }
        }

        return $told;
    }

    /** Once a day is enough: when WhatsApp is down, every message fails. */
    public function whatsAppFailed(Tenant $tenant): void
    {
        if (! Cache::add("attendance-whatsapp-failed:{$tenant->id}:".now()->toDateString(), true, now()->addDay())) {
            return;
        }
        $this->tell($tenant, $this->office($tenant, null), 'whatsapp', fn (string $locale): array => [
            'title' => (string) __('WhatsApp messages did not go out', [], $locale),
            'text' => (string) __('At least one message to parents failed today. Open the message history to see why and to try again.', [], $locale),
            'url' => '/admin/settings/attendance-alerts?status=failed',
        ]);
    }

    /** Teachers and the office open the same pages under different addresses. */
    public static function area(User $person): string
    {
        return in_array($person->getRelationValue('pivot')?->getAttribute('role'), [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true) ? '/admin' : '/teacher';
    }

    public static function day(string $date, string $locale): string
    {
        return CarbonImmutable::parse($date)->settings(['locale' => $locale])->isoFormat('D MMMM YYYY');
    }
}
