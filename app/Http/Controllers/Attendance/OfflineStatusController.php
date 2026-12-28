<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\OfflineAccessDevice;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\MarkingRules;
use App\Support\BranchMembership;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Which devices may record without a connection, and what became of their records. */
class OfflineStatusController extends Controller
{
    use AttendancePages;

    private const RESULTS = ['accepted', 'conflict', 'rejected'];

    public function __construct(private readonly StudentAccess $access, private readonly MarkingRules $rules, private readonly AttendanceSettings $settings) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $result = $this->text($request, 'result', 10);
        $result = in_array($result, self::RESULTS, true) ? $result : '';
        $names = $this->settings->names();
        $operations = DB::table('offline_sync_operations as o')->where('o.tenant_id', $this->tenant()->id)
            ->whereIn('o.device_id', $this->devices($user)->select('offline_access_devices.id'));
        $counts = (clone $operations)->where('o.server_received_at', '>=', now()->subDays(30))->groupBy('o.result')->selectRaw('o.result, COUNT(*) as total')->pluck('total', 'result');

        return Inertia::render('attendance/offline', [
            'devices' => $this->devices($user)->whereNull('revoked_at')->with('user:id,name')->orderByDesc('last_sync_at')->orderByDesc('id')->limit(100)->get()
                ->map(fn (OfflineAccessDevice $device): array => [
                    'id' => $device->id,
                    'name' => $device->name,
                    'person' => $device->user?->name,
                    'isOwn' => (int) $device->user_id === $user->id,
                    'classes' => count($device->class_ids ?? []),
                    'expires_at' => $device->expires_at?->toIso8601String(),
                    'expired' => $device->expires_at !== null && $device->expires_at->isPast(),
                    'last_sync_at' => $device->last_sync_at?->toIso8601String(),
                ])->values(),
            'operations' => $operations->when($result !== '', fn ($query) => $query->where('o.result', $result))
                ->join('offline_access_devices as d', 'd.id', '=', 'o.device_id')->join('users as u', 'u.id', '=', 'd.user_id')
                // The number of a student of another madrasa may have been sent. It gets no name here.
                ->leftJoin('students as s', fn ($join) => $join->on('s.id', '=', 'o.student_id')->on('s.tenant_id', '=', 'o.tenant_id'))
                ->leftJoin('classes as c', fn ($join) => $join->on('c.id', '=', 'o.class_id')->on('c.tenant_id', '=', 'o.tenant_id'))
                ->orderByDesc('o.id')->select(['o.id', 'o.attendance_date', 'o.session', 'o.status', 'o.result', 'o.result_detail', 'o.client_recorded_at', 'o.server_received_at', 'u.name as person', 's.name as student', 'c.name as class_name'])
                ->paginate(30)->withQueryString()
                ->through(fn (\stdClass $row): array => [
                    'id' => (int) $row->id, 'student' => $row->student, 'class' => $row->class_name, 'person' => $row->person,
                    'date' => substr((string) $row->attendance_date, 0, 10), 'session' => $names[$row->session] ?? $row->session, 'status' => $row->status,
                    'result' => $row->result, 'detail' => $row->result_detail,
                    'recorded_at' => $row->client_recorded_at === null ? null : now()->parse($row->client_recorded_at)->toIso8601String(),
                    'received_at' => now()->parse($row->server_received_at)->toIso8601String(),
                ]),
            'counts' => ['accepted' => (int) ($counts['accepted'] ?? 0), 'conflict' => (int) ($counts['conflict'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)],
            'enabled' => $this->settings->all()['offline_enabled'],
            'isOffice' => $this->rules->isOffice($user),
            'filters' => ['result' => $result],
            'base' => $this->base($request),
        ]);
    }

    /** A lost phone is shut out at once. What it had not sent yet stays on it. */
    public function destroy(Request $request, int $device): RedirectResponse
    {
        $this->devices($this->user($request))->whereKey($device)->firstOrFail()->update(['revoked_at' => now()]);

        return back()->with('success', __('The device can no longer send attendance.'));
    }

    /** @return Builder<OfflineAccessDevice> The office sees the devices of its people, everybody else the own ones. */
    private function devices(User $user): Builder
    {
        $branchId = $this->access->branchLimit($user);

        return OfflineAccessDevice::query()->where('offline_access_devices.tenant_id', $this->tenant()->id)
            ->when(! $user->isMadrasaAdmin(), fn (Builder $query) => $query->where(fn (Builder $own) => $own->where('offline_access_devices.user_id', $user->id)
                ->when($user->isBranchAdmin(), fn (Builder $more) => $more->orWhere(fn (Builder $branch) => app(BranchMembership::class)->limit($branch, (int) $branchId, 'offline_access_devices.user_id')))));
    }
}
