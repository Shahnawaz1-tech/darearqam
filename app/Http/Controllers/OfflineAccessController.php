<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\OfflineAccessDevice;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\SessionClock;
use App\Support\StudentAccess;
use App\Support\TeacherScope;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OfflineAccessController extends Controller
{
    public function __construct(private readonly AttendanceSettings $settings, private readonly SessionClock $clock) {}

    public function edit(Request $request, TenantContext $context): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $role = (string) $tenant->pivot->role;
        $classes = $this->availableClasses($request, $tenant);

        return Inertia::render('offline/setup', [
            'classes' => $classes->map(fn ($class): array => ['id' => (int) $class->id, 'name' => $class->name])->values(),
            'profile' => [
                'tenantId' => (int) $tenant->id,
                'tenantName' => $tenant->name,
                'userId' => (int) $request->user()->id,
                'role' => $role,
                'locale' => app()->getLocale(),
                'canRecordAttendance' => $this->settings->all()['offline_enabled'] && in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true),
            ],
            'rules' => [
                'enabled' => $this->settings->all()['offline_enabled'],
                'deviceDays' => $this->settings->all()['offline_device_days'],
                'days' => $this->settings->all()['offline_days'],
            ],
            'existingDevices' => OfflineAccessDevice::query()->where('tenant_id', $tenant->id)
                ->where('user_id', $request->user()->id)->whereNull('revoked_at')->orderByDesc('updated_at')
                ->get(['device_uuid', 'expires_at', 'last_sync_at'])
                ->map(fn (OfflineAccessDevice $device): array => [
                    'deviceId' => $device->device_uuid,
                    'expiresAt' => $device->expires_at?->toIso8601String(),
                    'lastSyncAt' => $device->last_sync_at?->toIso8601String(),
                ])->values(),
        ]);
    }

    public function enroll(Request $request, TenantContext $context): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'uuid'],
            'class_ids' => ['present', 'array', 'max:40'],
            'class_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        abort_unless($this->settings->all()['offline_enabled'], 422, __('Offline attendance is switched off in the attendance settings.'));
        $role = (string) $tenant->pivot->role;
        $classIds = array_values(array_unique(array_map('intval', $validated['class_ids'])));
        $allowedClasses = $this->availableClasses($request, $tenant)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        abort_unless(array_diff($classIds, $allowedClasses) === [], 403);

        $student = null;
        if ($role === Tenant::ROLE_STUDENT) {
            $student = Student::query()->where('tenant_id', $tenant->id)->where('user_id', $request->user()->id)->where('status', 'active')->first();
            abort_unless($student !== null, 403);
            $classIds = $student->class_id ? [(int) $student->class_id] : [];
        } elseif ($role === Tenant::ROLE_PARENT) {
            $classIds = [];
        } elseif ($allowedClasses !== [] && $classIds === []) {
            abort(422, __('Select at least one class to save its roster for offline use.'));
        }

        $deviceToken = Str::random(64);
        $device = OfflineAccessDevice::query()->firstOrNew([
            'tenant_id' => $tenant->id,
            'user_id' => $request->user()->id,
            'device_uuid' => $validated['device_id'],
        ]);
        $device->fill([
            'secret_hash' => hash('sha256', $deviceToken),
            'class_ids' => $classIds,
            'expires_at' => now()->addDays($this->settings->all()['offline_device_days']),
            'last_sync_at' => null,
            'revoked_at' => null,
        ])->save();

        $snapshot = $this->snapshot($request, $tenant, $role, $classIds, $student);

        return response()->json([
            'deviceToken' => $deviceToken,
            'snapshot' => $snapshot,
            'expiresAt' => $device->expires_at?->toIso8601String(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function revoke(Request $request, TenantContext $context, string $deviceId): RedirectResponse
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        OfflineAccessDevice::query()->where('tenant_id', $tenant->id)->where('user_id', $request->user()->id)
            ->where('device_uuid', $deviceId)->whereNull('revoked_at')->update(['revoked_at' => now()]);

        return back()->with('success', __('Offline access on this device has been revoked.'));
    }

    /** @return Collection<int, \stdClass> */
    private function availableClasses(Request $request, Tenant $tenant)
    {
        $role = (string) $tenant->pivot->role;
        $query = DB::table('classes')->where('tenant_id', $tenant->id)->where('is_active', true);
        if (in_array($role, [Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT], true)) {
            $query->where('branch_id', $request->user()->branch_id ?? -1);
        } elseif (in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true)) {
            $user = $request->user();
            $query->whereIn('id', app(TeacherScope::class)->lessons($user)->pluck('class')->unique()->all())->when($user->branch_id !== null, fn ($classes) => $classes->where('branch_id', $user->branch_id));
        } elseif (in_array($role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true)) {
            $query->whereRaw('1 = 0');
        }

        return $query->orderBy('name')->limit(200)->get(['id', 'name']);
    }

    /** @param list<int> $classIds @return array<string, mixed> */
    private function snapshot(Request $request, Tenant $tenant, string $role, array $classIds, ?Student $student): array
    {
        $snapshot = [
            'tenantId' => (int) $tenant->id,
            'tenantName' => $tenant->name,
            'userId' => (int) $request->user()->id,
            'role' => $role,
            'timezone' => $tenant->timezone ?: 'Asia/Karachi',
            'syncedAt' => now()->toIso8601String(),
            'sessions' => $this->settings->options(),
            'sessionNames' => $this->settings->names(),
            'leave' => [],
            'classes' => [],
            'students' => [],
            'attendance' => [],
            'children' => [],
        ];

        if ($role === Tenant::ROLE_STUDENT && $student !== null) {
            $own = $this->studentPayload($student);
            $snapshot['students'] = [$own];
            $snapshot['classes'] = $student->class_id ? DB::table('classes')->where('tenant_id', $tenant->id)->where('id', $student->class_id)->get(['id', 'name'])->map(fn ($class) => ['id' => (int) $class->id, 'name' => $class->name])->all() : [];
            $snapshot['attendance'] = DB::table('attendances')->where('tenant_id', $tenant->id)->where('student_id', $student->id)
                ->whereDate('date', '>=', now($tenant->timezone ?: 'Asia/Karachi')->subDays(30)->toDateString())->orderByDesc('date')->limit(60)
                ->get(['student_id', 'class_id', 'date', 'session', 'status'])->map(fn ($row): array => [
                    'studentId' => (int) $row->student_id, 'classId' => (int) $row->class_id,
                    'date' => substr((string) $row->date, 0, 10), 'session' => $row->session, 'status' => $row->status,
                ])->all();

            return $snapshot;
        }

        if ($role === Tenant::ROLE_PARENT) {
            $children = Student::query()->where('tenant_id', $tenant->id)
                ->whereHas('guardians', fn ($query) => $query->where('user_id', $request->user()->id)->where('tenant_id', $tenant->id))
                ->with(['class:id,name', 'section:id,name'])->limit(30)->get();
            $snapshot['children'] = $children->map(fn (Student $child): array => [
                ...$this->studentPayload($child),
                'attendance' => DB::table('attendances')->where('tenant_id', $tenant->id)->where('student_id', $child->id)
                    ->orderByDesc('date')->limit(30)->get(['date', 'session', 'status'])->map(fn ($row): array => [
                        'date' => substr((string) $row->date, 0, 10), 'session' => $row->session, 'status' => $row->status,
                    ])->all(),
            ])->all();

            return $snapshot;
        }

        $snapshot['classes'] = DB::table('classes')->where('tenant_id', $tenant->id)->whereIn('id', $classIds)->orderBy('name')
            ->get(['id', 'name'])->map(fn ($class): array => ['id' => (int) $class->id, 'name' => $class->name])->all();
        if ($classIds === []) {
            return $snapshot;
        }

        $students = DB::table('students')->where('tenant_id', $tenant->id)->where('status', 'active')->whereNull('deleted_at')
            ->whereIn('class_id', $classIds)->orderBy('name')->limit(5000)
            // A teacher of one section takes only that section along.
            ->when(in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true), fn ($query) => $query
                ->whereIn('id', app(StudentAccess::class)->scopeStudents($request->user())->toBase()->select('students.id')))
            ->get(['id', 'name', 'roll_number', 'admission_number', 'class_id', 'section_id']);
        abort_if($students->count() >= 5000, 422, __('Choose fewer classes so the offline roster stays manageable.'));
        $snapshot['students'] = $students->map(fn ($row): array => [
            'id' => (int) $row->id, 'name' => $row->name, 'rollNumber' => $row->roll_number,
            'admissionNumber' => $row->admission_number, 'classId' => (int) $row->class_id,
            'sectionId' => $row->section_id === null ? null : (int) $row->section_id,
        ])->all();
        $snapshot['attendance'] = $students->isEmpty() ? [] : DB::table('attendances')->where('tenant_id', $tenant->id)
            ->whereIn('student_id', $students->pluck('id'))->whereDate('date', '>=', now($tenant->timezone ?: 'Asia/Karachi')->subDays(30)->toDateString())
            ->orderByDesc('date')->limit(12000)->get(['student_id', 'class_id', 'date', 'session', 'status'])->map(fn ($row): array => [
                'studentId' => (int) $row->student_id, 'classId' => (int) $row->class_id,
                'date' => substr((string) $row->date, 0, 10), 'session' => $row->session, 'status' => $row->status,
            ])->all();
        // Approved leave from today on, so an absence is not marked by mistake.
        $snapshot['leave'] = LeaveRequest::query()->where('status', 'approved')->whereIn('student_id', $students->pluck('id'))
            ->whereDate('to_date', '>=', $this->clock->today())->get(['student_id', 'from_date', 'to_date'])
            ->map(fn (LeaveRequest $leave): array => [
                'studentId' => $leave->student_id, 'from' => $leave->from_date->toDateString(), 'to' => $leave->to_date->toDateString(),
            ])->all();

        return $snapshot;
    }

    /** @return array<string, mixed> */
    private function studentPayload(Student $student): array
    {
        return [
            'id' => (int) $student->id,
            'name' => $student->name,
            'rollNumber' => $student->roll_number,
            'admissionNumber' => $student->admission_number,
            'classId' => $student->class_id === null ? null : (int) $student->class_id,
            'className' => $student->class?->name,
            'sectionName' => $student->section?->name,
        ];
    }
}
