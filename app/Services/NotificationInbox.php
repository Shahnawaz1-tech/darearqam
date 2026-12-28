<?php

namespace App\Services;

use App\Models\Notice;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\OwnStudents;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Session\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What one person was told in the open madrasa, and the new notices for them.
 * Somebody with two madrasas never sees the news of the other one here.
 *
 * @phpstan-type Item array{id: string, type: string, title: string, message: string, category: string, action_url: string, action_label: string, read_at: string|null, is_read: bool, created_at: string|null, at: string|null, timestamp: int|float|string|null}
 */
class NotificationInbox
{
    /** The groups of the page. What fits none of them is under "other". */
    public const CATEGORIES = ['attendance', 'leave', 'report', 'reminder', 'notices', 'syllabus', 'exams', 'whatsapp', 'other'];

    private const LIVE = 'live-notice-';

    private const DISMISSED = 'dismissed_live_alerts';

    private const NOTICE_DAYS = 7;

    public function __construct(private readonly TenantContext $context, private readonly Store $session) {}

    /**
     * Notifications without a madrasa cannot be attributed safely and are left out.
     *
     * @return Builder<DatabaseNotification>
     */
    public function stored(User $user): Builder
    {
        $tenantId = $this->context->current()?->getKey();
        $query = DatabaseNotification::on(PlatformDatabase::name())
            ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->getKey());

        return $tenantId === null ? $query->whereRaw('1 = 0') : $query->where('data->tenant_id', $tenantId);
    }

    /** @return Collection<int, Item> For the bell. */
    public function latest(User $user, int $count = 20): Collection
    {
        return $this->newNotices($user)->concat($this->stored($user)->latest()->limit($count)->get()->toBase()->map($this->present(...)))->sortByDesc('timestamp')->values();
    }

    public function unread(User $user): int
    {
        return $this->newNotices($user)->count() + $this->stored($user)->whereNull('read_at')->count();
    }

    public function read(User $user, string $id): void
    {
        if (str_starts_with($id, self::LIVE)) {
            $this->dismiss([$id]);

            return;
        }
        $this->stored($user)->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function readAll(User $user): void
    {
        $this->dismiss($this->newNotices($user)->pluck('id')->all());
        $this->stored($user)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function remove(User $user, string $id): void
    {
        str_starts_with($id, self::LIVE) ? $this->dismiss([$id]) : $this->stored($user)->whereKey($id)->delete();
    }

    /** @return Item */
    public function present(DatabaseNotification $news): array
    {
        $data = $news->data;
        $url = is_string($data['action_url'] ?? null) ? $data['action_url'] : '';

        return [
            'id' => (string) $news->id,
            'type' => (string) ($data['type'] ?? 'system'),
            'title' => (string) ($data['title'] ?? __('Notification')),
            'message' => (string) ($data['message'] ?? ''),
            'category' => self::category($data['category'] ?? null),
            // Only pages of this app.
            'action_url' => str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : '/dashboard',
            'action_label' => (string) ($data['action_label'] ?? __('Open')),
            'read_at' => $news->read_at?->toIso8601String(),
            'is_read' => $news->read_at !== null,
            'created_at' => $news->created_at?->diffForHumans(),
            'at' => $news->created_at?->toIso8601String(),
            'timestamp' => $news->created_at?->timestamp,
        ];
    }

    public static function category(mixed $category): string
    {
        return in_array($category, self::CATEGORIES, true) ? $category : 'other';
    }

    /**
     * The notices of the last days that concern this person and were not opened yet.
     *
     * @return Collection<int, Item>
     */
    public function newNotices(User $user): Collection
    {
        $role = $this->context->current()?->pivot?->role;
        $dismissed = (array) $this->session->get(self::DISMISSED, []);

        [$classIds, $url] = match (true) {
            $role === Tenant::ROLE_STUDENT => [app(OwnStudents::class)->of($user)->pluck('class_id'), fn (Notice $notice): string => '/student/notices'],
            $role === Tenant::ROLE_PARENT => [
                ($children = app(OwnStudents::class)->of($user)->orderBy('id')->get(['id', 'class_id', 'tenant_id']))->pluck('class_id'),
                fn (Notice $notice): string => ($child = $children->first(fn (Student $child): bool => $notice->class_id === null || (int) $child->class_id === (int) $notice->class_id)) === null
                    ? '/parent/dashboard' : "/parent/children/{$child->id}?view=notices",
            ],
            in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true) => [app(ClassAccess::class)->query($user)->pluck('classes.id'), fn (Notice $notice): string => '/teacher/notices'],
            default => [collect(), null],
        };
        if ($url === null) {
            return collect();
        }

        return Notice::query()->published()->forTeacher($classIds->filter()->values())->where('published_at', '>=', now()->subDays(self::NOTICE_DAYS))->limit(5)->get()->toBase()
            ->reject(fn (Notice $notice): bool => isset($dismissed[self::LIVE.$notice->id]))
            ->map(fn (Notice $notice): array => $this->live($notice, $url($notice)))->values();
    }

    /** @return Item */
    private function live(Notice $notice, string $url): array
    {
        return [
            'id' => self::LIVE.$notice->id, 'type' => 'notices', 'title' => $notice->title, 'message' => Str::limit((string) $notice->body, 120), 'category' => 'notices',
            'action_url' => $url, 'action_label' => (string) __('Read notice'), 'read_at' => null, 'is_read' => false,
            'created_at' => $notice->published_at?->diffForHumans(), 'at' => $notice->published_at?->toIso8601String(), 'timestamp' => $notice->published_at?->timestamp,
        ];
    }

    /** @param array<array-key, string> $ids */
    private function dismiss(array $ids): void
    {
        $this->session->put(self::DISMISSED, [...(array) $this->session->get(self::DISMISSED, []), ...array_fill_keys($ids, true)]);
    }
}
