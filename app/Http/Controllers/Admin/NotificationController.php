<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdmissionStatus;
use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\Attendance;
use App\Models\MadrasaClass;
use App\Models\Notice;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\SessionClock;
use App\Support\StudentAccess;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Notification centre for the admin header.
 *
 * Two sources, both scoped to the current tenant and to what the user may see:
 *  1. Stored database notifications tagged with the current tenant_id.
 *  2. Live operational alerts computed from real records on every request
 *     (overdue fees, unmarked attendance, pending admissions, recent notices).
 *     They are never persisted; dismissing one hides it for this session until
 *     its underlying figure changes.
 */
class NotificationController extends Controller
{
    private const LIVE_PREFIX = 'live-';

    private const DISMISSED_KEY = 'dismissed_live_alerts';

    public function index(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $user = $request->user();
        $tenantId = $tenantContext->current()?->getKey();

        $live = $this->liveAlerts($request, $user);
        $stored = $this->storedQuery($user, $tenantId)
            ->latest()
            ->take(20)
            ->get()
            ->map(fn (DatabaseNotification $n): array => $this->present($n));

        $notifications = $live->concat($stored)->sortByDesc('timestamp')->values();

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => $notifications->where('is_read', false)->count(),
            'timestamp' => now()->toISOString(),
        ]);
    }

    public function markAsRead(Request $request, TenantContext $tenantContext, string $id): JsonResponse
    {
        $this->dismissOrMark($request, $tenantContext, $id, delete: false);

        return $this->countResponse($request, $tenantContext);
    }

    public function markAllAsRead(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $user = $request->user();

        foreach ($this->liveAlerts($request, $user) as $alert) {
            $this->dismissLive($request, $alert['id']);
        }

        $this->storedQuery($user, $tenantContext->current()?->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['success' => true, 'unread_count' => 0]);
    }

    public function destroy(Request $request, TenantContext $tenantContext, string $id): JsonResponse
    {
        $this->dismissOrMark($request, $tenantContext, $id, delete: true);

        return $this->countResponse($request, $tenantContext);
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    /**
     * Stored notifications for this user that belong to the current tenant.
     * Notifications without a tenant_id cannot be attributed safely and are hidden.
     */
    private function storedQuery(User $user, ?int $tenantId): Builder
    {
        /** @var Builder $query */
        $query = DatabaseNotification::on(PlatformDatabase::name())
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey());

        return $tenantId === null
            ? $query->whereRaw('1 = 0')
            : $query->where('data->tenant_id', $tenantId);
    }

    private function dismissOrMark(Request $request, TenantContext $tenantContext, string $id, bool $delete): void
    {
        if (Str::startsWith($id, self::LIVE_PREFIX)) {
            $this->dismissLive($request, $id);

            return;
        }

        $notification = $this->storedQuery($request->user(), $tenantContext->current()?->getKey())
            ->whereKey($id)
            ->first();

        if ($notification === null) {
            return;
        }

        $delete ? $notification->delete() : $notification->markAsRead();
    }

    private function dismissLive(Request $request, string $id): void
    {
        $dismissed = $request->session()->get(self::DISMISSED_KEY, []);
        $dismissed[$id] = true;
        $request->session()->put(self::DISMISSED_KEY, $dismissed);
    }

    private function countResponse(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $user = $request->user();
        $unread = $this->liveAlerts($request, $user)->count()
            + $this->storedQuery($user, $tenantContext->current()?->getKey())->whereNull('read_at')->count();

        return response()->json(['success' => true, 'unread_count' => $unread]);
    }

    /** @return array<string, mixed> */
    private function present(DatabaseNotification $n): array
    {
        $data = is_array($n->data) ? $n->data : (json_decode((string) $n->data, true) ?? []);

        return [
            'id' => (string) $n->id,
            'type' => $data['type'] ?? 'system',
            'title' => $data['title'] ?? 'Notification',
            'message' => $data['message'] ?? '',
            'category' => $data['category'] ?? 'general',
            'action_url' => $data['action_url'] ?? '/admin/dashboard',
            'action_label' => $data['action_label'] ?? 'View',
            'read_at' => $n->read_at?->toISOString(),
            'is_read' => $n->read_at !== null,
            'created_at' => $n->created_at?->diffForHumans(),
            'timestamp' => $n->created_at?->timestamp,
        ];
    }

    /**
     * Alerts derived from current records, scoped by StudentAccess so branch
     * admins and accountants only ever see figures for their own branch.
     * The id embeds the figure, so a dismissed alert returns when it changes.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function liveAlerts(Request $request, User $user): Collection
    {
        $access = app(StudentAccess::class);
        $scopeStudents = fn ($q) => $access->scope($q, $user);
        $canManage = $user->isMadrasaAdmin() || $user->isBranchAdmin();
        $now = Carbon::now();
        $alerts = collect();

        $overdue = StudentFeeInvoice::overdue()->whereHas('student', $scopeStudents)->count();
        if ($overdue > 0) {
            $alerts->push($this->alert(
                "overdue-fees-{$overdue}",
                'fees',
                trans_choice(':count fee record is overdue|:count fee records are overdue', $overdue, ['count' => $overdue]),
                __('Follow up on unpaid fees past their due date.'),
                '/admin/fees',
                __('View fees'),
                $now,
            ));
        }

        if ($canManage) {
            // The day and the session of the madrasa. On a day off nothing is missing.
            $clock = app(SessionClock::class);
            $today = $clock->today();
            $session = $clock->current();
            $begun = $session !== null && $clock->state($session) !== 'early' && $clock->dayOff($today, $access->branchLimit($user)) === null;
            $classesWithStudents = ! $begun ? collect() : MadrasaClass::active()
                ->when($session['class_ids'] !== [] || $session['section_ids'] !== [], fn ($query) => $query->whereKey([...$session['class_ids'], ...$session['section_classes']]))
                ->whereHas('students', fn ($q) => $access->scope($q, $user)->where('status', 'active'))
                ->pluck('id');
            $markedClasses = Attendance::whereDate('date', $today)
                ->whereIn('session', [$session['key'] ?? AttendanceSettings::LEGACY, AttendanceSettings::LEGACY])
                ->whereIn('class_id', $classesWithStudents)
                ->distinct()
                ->pluck('class_id');
            $unmarked = $classesWithStudents->diff($markedClasses)->count();

            if ($unmarked > 0) {
                $alerts->push($this->alert(
                    "attendance-{$today}-{$session['key']}-{$unmarked}",
                    'attendance',
                    trans_choice(':count class has no attendance today|:count classes have no attendance today', $unmarked, ['count' => $unmarked]),
                    __('Mark today\'s attendance so reports stay accurate.'),
                    '/admin/attendance/dashboard',
                    __('Open attendance'),
                    $now,
                ));
            }

            if ($user->can('viewAny', AdmissionApplication::class)) {
                $branch = $access->branchLimit($user);
                $new = AdmissionApplication::query()->where('status', 'pending')->when($branch !== null, fn ($query) => $query->where('branch_id', $branch))->count();
                if ($new > 0) {
                    $alerts->push($this->alert(
                        "admission-applications-{$new}",
                        'system',
                        trans_choice(':count new admission application|:count new admission applications', $new, ['count' => $new]),
                        __('Families are waiting for an answer.'),
                        '/admin/admission-applications?status=pending',
                        __('Review'),
                        $now,
                    ));
                }
                $papers = AdmissionApplication::query()->whereIn('status', AdmissionStatus::open())->where('status', '!=', 'pending')
                    ->when($branch !== null, fn ($query) => $query->where('branch_id', $branch))
                    ->whereHas('documents', fn ($file) => $file->whereNull('superseded_at')->where('status', 'submitted')
                        ->whereNull('uploaded_by_id')->where('created_at', '>=', $now->copy()->subDays(14)))->count();
                if ($papers > 0) {
                    $alerts->push($this->alert(
                        "admission-papers-{$papers}",
                        'system',
                        trans_choice(':count application has new papers to check|:count applications have new papers to check', $papers, ['count' => $papers]),
                        __('A family sent papers. Check them so that the admission can go on.'),
                        '/admin/admissions/reports?report=documents',
                        __('Review'),
                        $now,
                    ));
                }
            }

            $pending = $access->scope(Student::query(), $user)->where('status', 'pending_admission')->count();
            if ($pending > 0) {
                $alerts->push($this->alert(
                    "pending-admissions-{$pending}",
                    'system',
                    trans_choice(':count admission is pending|:count admissions are pending', $pending, ['count' => $pending]),
                    __('Review and approve new admissions.'),
                    '/admin/students?status=pending_admission',
                    __('Review'),
                    $now,
                ));
            }
        }

        $notice = Notice::published()
            ->where('published_at', '>=', $now->copy()->subDays(7))
            ->latest('published_at')
            ->first();
        if ($notice !== null) {
            $alerts->push($this->alert(
                "notice-{$notice->id}",
                'notices',
                $notice->title,
                Str::limit((string) ($notice->body ?? ''), 90),
                '/admin/notices',
                __('Read notice'),
                $notice->published_at ?? $now,
            ));
        }

        $dismissed = $request->session()->get(self::DISMISSED_KEY, []);

        return $alerts
            ->reject(fn (array $a): bool => isset($dismissed[$a['id']]))
            ->values();
    }

    /** @return array<string, mixed> */
    private function alert(string $key, string $category, string $title, string $message, string $url, string $label, CarbonInterface $at): array
    {
        return [
            'id' => self::LIVE_PREFIX.$key,
            'type' => $category,
            'title' => $title,
            'message' => $message,
            'category' => $category,
            'action_url' => $url,
            'action_label' => $label,
            'read_at' => null,
            'is_read' => false,
            'created_at' => $at->diffForHumans(),
            'timestamp' => $at->timestamp,
        ];
    }
}
