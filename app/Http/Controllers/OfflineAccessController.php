<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\OfflineAccessDevice;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\OfflineCopy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The devices of a person that work without a connection. */
class OfflineAccessController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly AttendanceSettings $settings, private readonly OfflineCopy $copies) {}

    public function edit(Request $request): Response
    {
        $tenant = $this->tenant();
        $role = $this->role($tenant);
        $rules = $this->settings->all();
        $devices = $this->devices($request)->whereNull('revoked_at')->orderByDesc('updated_at')->get();
        $names = DB::table('classes')->where('tenant_id', $tenant->id)
            ->whereIn('id', $devices->pluck('class_ids')->flatten()->unique()->all())->orderBy('name')->pluck('name', 'id');
        $records = in_array($role, OfflineCopy::RECORDERS, true);

        return Inertia::render('offline/setup', [
            'classes' => $this->copies->classes($this->user($request), $tenant, $role)
                ->map(fn (\stdClass $class): array => ['id' => (int) $class->id, 'name' => $class->name, 'students' => $class->students])->values(),
            'profile' => [
                'tenantId' => (int) $tenant->id,
                'tenantName' => $tenant->name,
                'userId' => (int) $this->user($request)->id,
                'role' => $role,
                'locale' => app()->getLocale(),
                'canRecordAttendance' => $records,
            ],
            'rules' => [
                'enabled' => $rules['offline_enabled'],
                'deviceDays' => $rules['offline_device_days'],
                'days' => $rules['offline_days'],
                'mostClasses' => OfflineCopy::MOST_CLASSES,
            ],
            'existingDevices' => $devices->map(fn (OfflineAccessDevice $device): array => [
                'deviceId' => $device->device_uuid,
                'name' => $device->name,
                'classIds' => $device->class_ids ?? [],
                'classes' => $names->only($device->class_ids ?? [])->values()->all(),
                'expiresAt' => $device->expires_at?->toIso8601String(),
                'lastSyncAt' => $device->last_sync_at?->toIso8601String(),
            ])->values(),
            // Where the records of the devices are listed, for those who send any.
            'historyUrl' => ! $records ? null : route(in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true) ? 'teacher.attendance.offline' : 'admin.attendance.offline', absolute: false),
        ]);
    }

    public function enroll(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'uuid'],
            'name' => ['nullable', 'string', 'max:60'],
            'class_ids' => ['present', 'array', 'max:'.OfflineCopy::MOST_CLASSES],
            'class_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $tenant = $this->tenant();
        $user = $this->user($request);
        $rules = $this->settings->all();
        abort_unless($rules['offline_enabled'], 422, __('Offline attendance is switched off in the attendance settings.'));
        $role = $this->role($tenant);
        $classIds = array_values(array_unique(array_map(intval(...), $validated['class_ids'])));
        $allowed = $this->allowedClasses($request, $tenant, $role);
        abort_unless(array_diff($classIds, $allowed) === [], 403);

        if ($role === Tenant::ROLE_STUDENT) {
            $student = $this->copies->ownStudent($user, $tenant);
            abort_unless($student !== null, 403);
            $classIds = $student->class_id ? [(int) $student->class_id] : [];
        } elseif ($allowed !== [] && $classIds === []) {
            abort(422, __('Select at least one class to save its roster for offline use.'));
        }

        $token = Str::random(64);
        $device = $this->devices($request)->where('device_uuid', $validated['device_id'])->firstOrNew([], [
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'device_uuid' => $validated['device_id'],
        ]);
        if (filled($validated['name'] ?? null)) {
            $device->name = trim($validated['name']);
        }
        $device->fill([
            'secret_hash' => hash('sha256', $token),
            'class_ids' => $classIds,
            'expires_at' => now()->addDays($rules['offline_device_days']),
            'revoked_at' => null,
        ])->save();

        return $this->private([
            'deviceToken' => $token,
            'snapshot' => $this->copies->make($user, $tenant, $role, $classIds),
            'expiresAt' => $device->expires_at?->toIso8601String(),
        ]);
    }

    /**
     * Brings the copy on a device up to date while its person is signed in. The
     * key of the device alone is not enough: it lies on the device without the PIN.
     */
    public function copy(Request $request, string $deviceId): JsonResponse
    {
        $tenant = $this->tenant();
        $device = $this->devices($request)->where('device_uuid', $deviceId)->firstOrFail();
        abort_if($device->revoked_at !== null || $device->expires_at?->isPast(), 410, __('This device permission has expired or been revoked.'));
        abort_unless($this->settings->all()['offline_enabled'], 423, __('Offline attendance is switched off in the attendance settings.'));
        $role = $this->role($tenant);
        // A class that was taken from a teacher in the meantime does not come along any more.
        $classIds = array_values(array_intersect($device->class_ids ?? [], $this->allowedClasses($request, $tenant, $role)));

        return $this->private([
            'snapshot' => $this->copies->make($this->user($request), $tenant, $role, $classIds),
            'expiresAt' => $device->expires_at?->toIso8601String(),
        ]);
    }

    public function rename(Request $request, string $deviceId): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $this->devices($request)->where('device_uuid', $deviceId)->whereNull('revoked_at')->firstOrFail()->update(['name' => $validated['name']]);

        return back()->with('success', __('The device has a new name.'));
    }

    public function revoke(Request $request, string $deviceId): RedirectResponse
    {
        $this->devices($request)->where('device_uuid', $deviceId)->whereNull('revoked_at')->update(['revoked_at' => now()]);

        return back()->with('success', __('Offline access on this device has been revoked.'));
    }

    /** @return Builder<OfflineAccessDevice> Only the own devices, also for the office. */
    private function devices(Request $request): Builder
    {
        return OfflineAccessDevice::query()->where('tenant_id', $this->tenant()->id)->where('user_id', $this->user($request)->id);
    }

    /** @return list<int> */
    private function allowedClasses(Request $request, Tenant $tenant, string $role): array
    {
        return array_values($this->copies->classes($this->user($request), $tenant, $role)->pluck('id')->map(intval(...))->all());
    }

    private function role(Tenant $tenant): string
    {
        return (string) $tenant->pivot->role;
    }

    /** @param array<string, mixed> $answer */
    private function private(array $answer): JsonResponse
    {
        return response()->json($answer)->header('Cache-Control', 'no-store, private');
    }
}
