<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\OfflineAccessDevice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\ApprovedLeave;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\MarkingRules;
use App\Services\Attendance\SessionClock;
use App\Services\AttendanceService;
use App\Services\MadrasaCodes;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Takes in what a device recorded without a connection. Every record has its
 * own number, so sending it twice changes nothing, and it never overwrites what
 * somebody saved here in the meantime.
 */
class OfflineAttendanceSyncController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceSettings $settings,
        private readonly MarkingRules $rules,
        private readonly SessionClock $clock,
        private readonly ApprovedLeave $leave,
        private readonly ClassAccess $classes,
        private readonly StudentAccess $students,
        private readonly MadrasaCodes $codes,
    ) {}

    public function __invoke(Request $request, TenantContext $context): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string', 'size:64'],
            'operations' => ['required', 'array', 'min:1', 'max:50'],
            'operations.*.operation_id' => ['required', 'uuid', 'distinct'],
            'operations.*.student_id' => ['required', 'integer', 'min:1'],
            'operations.*.class_id' => ['required', 'integer', 'min:1'],
            'operations.*.date' => ['required', 'date_format:Y-m-d'],
            // An unknown session is refused alone, so that it does not hold up the others.
            'operations.*.session' => ['required', 'string', 'max:20'],
            'operations.*.status' => ['required', Rule::in(AttendanceSettings::STATUSES)],
            'operations.*.client_recorded_at' => ['nullable', 'date'],
        ]);

        // This route has no session, so the enrolled device decides the madrasa.
        // Its records, the device's own included, are only open once that is known.
        $tenant = $this->codes->madrasa(MadrasaCodes::DEVICE, $validated['device_token']);
        abort_unless($tenant !== null, 401, __('This device permission has expired or been revoked.'));
        [$previousTenants, $previousTenant] = [$context->tenants(), $context->current()];
        $context->initialize(new Collection([$tenant]), $tenant);

        try {
            $device = OfflineAccessDevice::query()->where('tenant_id', $tenant->id)
                ->where('secret_hash', hash('sha256', $validated['device_token']))
                ->whereNull('revoked_at')->where('expires_at', '>', now())->first();
            abort_unless($device !== null, 401, __('This device permission has expired or been revoked.'));
            $user = User::query()->find($device->user_id);
            abort_unless($user !== null && $user->is_active
                && ! in_array($user->registration_status, ['pending', 'rejected', 'suspended'], true), 401);
            // The device keeps its records and can send them again later.
            abort_unless($tenant->isWritable(), 423, __('This school cannot receive records at the moment.'));
            $role = PlatformDatabase::table('tenant_user')->where('tenant_id', $tenant->id)->where('user_id', $user->id)
                ->whereNull('suspended_at')->value('role');
            abort_unless(is_string($role), 403, __('Your account no longer has access to this school.'));

            abort_unless($this->settings->all()['offline_enabled'], 423, __('Offline attendance is switched off in the attendance settings.'));
            $results = [];
            foreach ($validated['operations'] as $operation) {
                $results[] = $this->syncOne($device, $tenant, $user, $role, $operation);
            }
            $device->update(['last_sync_at' => now()]);
        } finally {
            $context->initialize($previousTenants, $previousTenant);
        }

        return response()->json(['results' => $results])->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array{operationId: string, status: string, detail: string}
     */
    private function syncOne(OfflineAccessDevice $device, Tenant $tenant, User $user, string $role, array $operation): array
    {
        return DB::transaction(function () use ($device, $tenant, $user, $role, $operation): array {
            $mine = fn () => DB::table('offline_sync_operations')->where('device_id', $device->id)->where('operation_uuid', $operation['operation_id']);
            $created = DB::table('offline_sync_operations')->insertOrIgnore([
                'tenant_id' => $tenant->id,
                'device_id' => $device->id,
                'operation_uuid' => $operation['operation_id'],
                'student_id' => $operation['student_id'],
                'class_id' => $operation['class_id'],
                'attendance_date' => $operation['date'],
                'session' => $operation['session'],
                'status' => $operation['status'],
                'result' => 'processing',
                'server_received_at' => now(),
                'client_recorded_at' => $this->recordedAt($operation),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($created !== 1) {
                $previous = $mine()->first();

                return ['operationId' => $operation['operation_id'], 'status' => $previous->result ?? 'processing', 'detail' => $previous->result_detail ?? __('Synchronization is still processing.')];
            }

            [$status, $detail] = $this->apply($device, $tenant, $user, $role, $operation);
            $detail = mb_substr($detail, 0, 120);
            $mine()->update(['result' => $status, 'result_detail' => $detail, 'updated_at' => now()]);

            return ['operationId' => $operation['operation_id'], 'status' => $status, 'detail' => $detail];
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array{string, string} accepted, conflict or rejected, and what to tell the person.
     */
    private function apply(OfflineAccessDevice $device, Tenant $tenant, User $user, string $role, array $operation): array
    {
        $refusal = $this->refusal($device, $user, $role, $operation);
        if ($refusal !== null) {
            return ['rejected', $refusal];
        }
        $student = $this->students->scopeStudents($user)->whereKey($operation['student_id'])->where('status', 'active')
            ->where('class_id', $operation['class_id'])->first();
        if ($student === null || Gate::forUser($user)->denies('manageAttendance', $student)) {
            return ['rejected', (string) __('Student is no longer active in this class.')];
        }
        $closed = $this->rules->refusal($user, $operation['date'], $student->branch_id);
        if ($closed !== null) {
            return ['rejected', $closed];
        }

        $find = fn (): ?Attendance => Days::between(Attendance::query(), 'date', $operation['date'], $operation['date'])
            ->where('student_id', $student->id)->where('session', $operation['session'])->first();
        if ($find() === null && $this->rules->isLocked($user, (int) $student->class_id, $student->section_id, $operation['date'], $operation['session'])) {
            return ['rejected', (string) __('This register has been handed in. Ask for a correction to change it.')];
        }

        $saved = $this->attendance->saveStudentAttendance($tenant, $operation['date'], $operation['session'], [[
            'student_id' => $student->id, 'class_id' => (int) $student->class_id, 'section_id' => $student->section_id, 'status' => $operation['status'],
        ]], $user->id, ['source' => 'offline', 'keep_existing' => true, 'marked_at' => $this->recordedAt($operation)]);
        if ($saved > 0) {
            return ['accepted', (string) __('Attendance synchronized.')];
        }

        // Somebody was quicker. Nothing is lost when both say the same.
        $there = $find()?->status;
        $same = $there === $operation['status']
            || ($there === 'leave' && $operation['status'] === 'absent' && $this->leave->ofStudents([$student->id], $operation['date']) !== []);

        return $same ? ['accepted', (string) __('The same attendance was already saved.')]
            : ['conflict', (string) __('Attendance was already changed on another device; the existing record was kept.')];
    }

    /** @param array<string, mixed> $operation */
    private function refusal(OfflineAccessDevice $device, User $user, string $role, array $operation): ?string
    {
        if ($role === Tenant::ROLE_STUDENT) {
            return (string) __('Self check-in is not available. Show your ID card to the attendance operator.');
        }
        if (! in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true)) {
            return (string) __('This account can view offline data but cannot submit attendance.');
        }

        $classId = (int) $operation['class_id'];
        if (! in_array($classId, array_map(intval(...), $device->class_ids ?? []), true)) {
            return (string) __('This class was not included in the device download.');
        }
        $today = $this->clock->today();
        $oldest = CarbonImmutable::parse($today)->subDays($this->settings->all()['offline_days'])->toDateString();
        if ($operation['date'] < $oldest || $operation['date'] > $today) {
            return (string) __('Attendance date is outside the allowed offline window.');
        }
        $session = $this->settings->session($operation['session']);
        if (! in_array($operation['session'], $this->settings->keys(), true)
            || ($session !== null && $session['class_ids'] !== [] && ! in_array($classId, $session['class_ids'], true))) {
            return (string) __('This session is no longer used for this class.');
        }

        return $this->classes->allows($user, $classId) ? null : (string) __('Your class assignment no longer permits attendance changes.');
    }

    /**
     * When it was marked on the device, unless its clock is plainly wrong.
     *
     * @param  array<string, mixed>  $operation
     */
    private function recordedAt(array $operation): ?CarbonImmutable
    {
        if (! isset($operation['client_recorded_at'])) {
            return null;
        }
        $at = CarbonImmutable::parse($operation['client_recorded_at'])->utc();

        return $at->between(now()->subDays(61), now()->addMinutes(5)) ? $at : null;
    }
}
