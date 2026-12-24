<?php

namespace App\Http\Controllers;

use App\Models\OfflineAccessDevice;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OfflineAttendanceSyncController extends Controller
{
    public function __invoke(Request $request, AttendanceService $attendance, TenantContext $context): JsonResponse
    {
        $validated = $request->validate([
            'device_token' => ['required', 'string', 'size:64'],
            'operations' => ['required', 'array', 'min:1', 'max:50'],
            'operations.*.operation_id' => ['required', 'uuid'],
            'operations.*.student_id' => ['required', 'integer', 'min:1'],
            'operations.*.class_id' => ['required', 'integer', 'min:1'],
            'operations.*.date' => ['required', 'date_format:Y-m-d'],
            'operations.*.session' => ['required', Rule::in(['morning', 'evening', 'daily'])],
            'operations.*.status' => ['required', Rule::in(['present', 'absent', 'late', 'half_day', 'leave', 'excused'])],
            'operations.*.client_recorded_at' => ['nullable', 'date'],
        ]);

        $device = OfflineAccessDevice::query()->where('secret_hash', hash('sha256', $validated['device_token']))
            ->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        abort_unless($device !== null, 401, __('This device permission has expired or been revoked.'));
        $tenant = Tenant::query()->find($device->tenant_id);
        $user = User::query()->find($device->user_id);
        abort_unless($tenant !== null && $user !== null && $user->is_active, 401);
        // The device keeps its records and can send them again later.
        abort_unless($tenant->isWritable(), 423, __('This school cannot receive records at the moment.'));
        $role = DB::table('tenant_user')->where('tenant_id', $tenant->id)->where('user_id', $user->id)
            ->whereNull('suspended_at')->value('role');
        abort_unless(is_string($role), 403, __('Your account no longer has access to this school.'));

        // This route has no session, so the enrolled device decides the madrasa.
        // Tenant-scoped models return nothing until that context is set.
        [$previousTenants, $previousTenant] = [$context->tenants(), $context->current()];
        $context->initialize(new Collection([$tenant]), $tenant);

        try {
            $results = [];
            foreach ($validated['operations'] as $operation) {
                $results[] = $this->syncOne($device, $tenant, $user, $role, $operation, $attendance);
            }
            $device->update(['last_sync_at' => now()]);
        } finally {
            $context->initialize($previousTenants, $previousTenant);
        }

        return response()->json(['results' => $results])->header('Cache-Control', 'no-store, private');
    }

    /** @param array<string, mixed> $operation @return array{operationId:string,status:string,detail:string} */
    private function syncOne(OfflineAccessDevice $device, Tenant $tenant, User $user, string $role, array $operation, AttendanceService $attendance): array
    {
        $existingOperation = DB::table('offline_sync_operations')->where('device_id', $device->id)->where('operation_uuid', $operation['operation_id'])->first();
        if ($existingOperation !== null) {
            return $this->result($operation['operation_id'], $existingOperation->result, $existingOperation->result_detail);
        }

        return DB::transaction(function () use ($device, $tenant, $user, $role, $operation, $attendance): array {
            $now = now();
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
                'server_received_at' => $now,
                'client_recorded_at' => $operation['client_recorded_at'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($created !== 1) {
                $previous = DB::table('offline_sync_operations')->where('device_id', $device->id)->where('operation_uuid', $operation['operation_id'])->first();

                return $this->result($operation['operation_id'], $previous?->result ?? 'processing', $previous?->result_detail);
            }

            $detail = $this->authorizationFailure($device, $tenant, $user, $role, $operation);
            if ($detail !== null) {
                $this->finish($device, $operation['operation_id'], 'rejected', $detail);

                return $this->result($operation['operation_id'], 'rejected', $detail);
            }

            $student = Student::query()->where('tenant_id', $tenant->id)->whereKey($operation['student_id'])
                ->where('status', 'active')->where('class_id', $operation['class_id'])->first();
            if ($student === null) {
                $detail = (string) __('Student is no longer active in this class.');
                $this->finish($device, $operation['operation_id'], 'rejected', $detail);

                return $this->result($operation['operation_id'], 'rejected', $detail);
            }

            $saved = $attendance->saveOfflineStudentAttendance(
                $tenant,
                $operation['date'],
                $operation['session'],
                (int) $student->id,
                (int) $student->class_id,
                $student->section_id === null ? null : (int) $student->section_id,
                $operation['status'],
                (int) $user->id,
            );
            $result = $saved ? 'accepted' : 'conflict';
            $detail = $saved ? __('Attendance synchronized.') : __('Attendance was already changed on another device; the existing record was kept.');
            $this->finish($device, $operation['operation_id'], $result, $detail);

            return $this->result($operation['operation_id'], $result, $detail);
        }, 3);
    }

    /** @param array<string, mixed> $operation */
    private function authorizationFailure(OfflineAccessDevice $device, Tenant $tenant, User $user, string $role, array $operation): ?string
    {
        $classId = (int) $operation['class_id'];
        $studentId = (int) $operation['student_id'];
        $classIds = array_map('intval', $device->class_ids ?? []);
        if (! in_array($classId, $classIds, true)) {
            return (string) __('This class was not included in the device download.');
        }

        $today = CarbonImmutable::now($tenant->timezone ?: 'Asia/Karachi')->toDateString();
        $minDate = CarbonImmutable::parse($today)->subDays(7)->toDateString();
        if ($operation['date'] < $minDate || $operation['date'] > $today) {
            return (string) __('Attendance date is outside the allowed offline window.');
        }

        $class = DB::table('classes')->where('tenant_id', $tenant->id)->where('id', $classId)->first(['branch_id']);
        if ($class === null) {
            return (string) __('Class no longer belongs to this school.');
        }
        $student = Student::query()->where('tenant_id', $tenant->id)->whereKey($studentId)->where('status', 'active')->first();
        if ($student === null || (int) $student->class_id !== $classId) {
            return (string) __('Student is no longer active in this class.');
        }

        if (in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true)) {
            return null;
        }
        if ($role === Tenant::ROLE_BRANCH_ADMIN) {
            return $user->branch_id !== null && (int) $class->branch_id === (int) $user->branch_id && (int) $student->branch_id === (int) $user->branch_id
                ? null : (string) __('This class is outside your branch access.');
        }
        if (in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true)) {
            $assigned = DB::table('teacher_class')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('class_id', $classId)->exists()
                || DB::table('timetable_slots')->where('tenant_id', $tenant->id)->where('teacher_id', $user->id)->where('class_id', $classId)->exists()
                || DB::table('courses')->where('tenant_id', $tenant->id)->where('teacher_id', $user->id)->where('class_id', $classId)->exists();

            return $assigned && ($user->branch_id === null || (int) $class->branch_id === (int) $user->branch_id)
                ? null : (string) __('Your class assignment no longer permits attendance changes.');
        }
        if ($role === Tenant::ROLE_STUDENT) {
            return (string) __('Self check-in is not available. Show your ID card to the attendance operator.');
        }

        return (string) __('This account can view offline data but cannot submit attendance.');
    }

    private function finish(OfflineAccessDevice $device, string $operationId, string $status, string $detail): void
    {
        DB::table('offline_sync_operations')->where('device_id', $device->id)->where('operation_uuid', $operationId)
            ->update(['result' => $status, 'result_detail' => $detail, 'updated_at' => now()]);
    }

    /** @return array{operationId:string,status:string,detail:string} */
    private function result(string $operationId, ?string $status, ?string $detail): array
    {
        return ['operationId' => $operationId, 'status' => $status ?? 'processing', 'detail' => $detail ?? __('Synchronization is still processing.')];
    }
}
