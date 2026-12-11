<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceQrCredential;
use App\Models\MadrasaClass;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceQrCredentialService;
use App\Services\AttendanceService;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceQrController extends Controller
{
    public function index(Request $request, TenantContext $context, AttendanceQrCredentialService $credentials): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $filters = $request->validate([
            'type'     => ['nullable', 'in:student,staff'],
            'search'   => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
        ]);
        $type    = $filters['type'] ?? 'student';
        $search  = trim($filters['search'] ?? '');
        $classId = isset($filters['class_id']) ? (int) $filters['class_id'] : null;
        $branchId = app(StudentAccess::class)->authorizedBranchId($request->user());

        $classes = MadrasaClass::active()
            ->where('tenant_id', $tenant->id)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('name')->get(['id', 'name']);

        if ($type === 'student') {
            $people = Student::query()->where('tenant_id', $tenant->id)->where('status', 'active')
                ->with(['class:id,name', 'section:id,name', 'academicSession:id,name'])
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->when($classId !== null, fn ($query) => $query->where('class_id', $classId))
                ->when($search !== '', fn ($query) => $query->where(fn ($sub) => $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('admission_number', 'like', "%{$search}%")->orWhere('roll_number', 'like', "%{$search}%")))
                ->orderBy('name')->paginate(50)->withQueryString();

            $people->getCollection()->transform(function (Student $student) use ($tenant, $credentials): array {
                $credential = $credentials->issue((int) $tenant->id, 'student', (int) $student->id);
                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'email' => $student->email,
                    'father_name' => $student->father_name,
                    'mother_name' => $student->mother_name,
                    'detail' => $student->admission_number ?? $student->roll_number ?? 'Student',
                    'admission_number' => $student->admission_number,
                    'roll_number' => $student->roll_number,
                    'class_name' => $student->class?->name,
                    'section_name' => $student->section?->name,
                    'session_name' => $student->academicSession?->name ?? $student->academic_year ?? $student->session,
                    'date_of_birth' => $student->date_of_birth?->format('d M Y'),
                    'blood_group' => $student->blood_group,
                    'phone' => $student->phone,
                    'address' => $student->address,
                    'admission_date' => $student->admission_date?->format('d M Y'),
                    'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
                    'qrSvg' => $credentials->svg(route('documents.verify-id-card', ['token' => $credentials->token($credential)])),
                ];
            });
        } else {
            $people = $tenant->users()->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
                ->when($branchId !== null, fn ($query) => $query->where('users.branch_id', $branchId))
                ->when($search !== '', fn ($query) => $query->where(fn ($sub) => $sub->where('users.name', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%")))
                ->orderBy('users.name')->paginate(50)->withQueryString();

            $people->getCollection()->transform(function (User $user) use ($tenant, $credentials): array {
                $credential = $credentials->issue((int) $tenant->id, 'user', (int) $user->id);
                return ['id' => $user->id, 'name' => $user->name, 'detail' => $user->pivot->role === Tenant::ROLE_STAFF ? 'Teacher' : 'Staff',
                    'photo' => $user->avatar, 'qrSvg' => $credentials->svg($credentials->token($credential)),
                    'admission_number' => null, 'roll_number' => null, 'class_name' => null, 'section_name' => null,
                    'father_name' => null, 'mother_name' => null, 'email' => $user->email, 'session_name' => null,
                    'date_of_birth' => null, 'blood_group' => null,
                    'phone' => $user->phone, 'address' => null, 'admission_date' => null];
            });
        }

        return Inertia::render('admin/attendance/id-cards', [
            'people'        => $people,
            'filters'       => ['type' => $type, 'search' => $search, 'class_id' => $classId],
            'classes'       => $classes,
            'schoolName'    => $tenant->name,
            'schoolPhone'   => $tenant->contact_phone,
            'schoolAddress' => $tenant->address,
            'schoolLogo'    => $tenant->logo_path ? asset('storage/'.$tenant->logo_path) : null,
        ]);
    }

    public function studentProfile(TenantContext $context, AttendanceQrCredentialService $credentials): array
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $student = Student::query()->where('user_id', auth()->id())->where('tenant_id', $tenant->id)->firstOrFail();
        $credential = $credentials->issue((int) $tenant->id, 'student', (int) $student->id);
        return ['qrSvg' => $credentials->svg($credentials->token($credential)), 'checkInUrl' => route('student.attendance.check-in')];
    }

    public function staffCard(Request $request, TenantContext $context, AttendanceQrCredentialService $credentials): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        abort_unless($tenant->users()->whereKey($request->user()->id)->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->exists(), 403);
        $credential = $credentials->issue((int) $tenant->id, 'user', (int) $request->user()->id);
        return Inertia::render('staff/id-card', [
            'idCard' => ['schoolName' => $tenant->name, 'name' => $request->user()->name, 'role' => 'Teacher / Staff',
                'qrSvg' => $credentials->svg($credentials->token($credential))],
        ]);
    }

    public function scanPage(): Response
    {
        return Inertia::render('admin/attendance/scan', ['scanUrl' => route('attendance.qr.scan')]);
    }

    public function reissue(Request $request, TenantContext $context, AttendanceQrCredentialService $credentials, string $type, int $subjectId): RedirectResponse
    {
        abort_unless(in_array($type, ['student', 'staff'], true), 404);
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $branchId = app(StudentAccess::class)->authorizedBranchId($request->user());
        if ($type === 'student') {
            $person = Student::query()->where('tenant_id', $tenant->id)->whereKey($subjectId)->where('status', 'active')->firstOrFail();
            abort_unless($request->user()->isMadrasaAdmin() || ($branchId !== null && (int) $person->branch_id === $branchId), 403);
            $subjectType = 'student';
        } else {
            $person = $tenant->users()->whereKey($subjectId)->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->firstOrFail();
            abort_unless($request->user()->isMadrasaAdmin() || ($branchId !== null && (int) $person->branch_id === $branchId), 403);
            $subjectType = 'user';
        }
        $credentials->rotate((int) $tenant->id, $subjectType, (int) $person->id);
        return back()->with('success', 'QR ID reissued. The previous card no longer works.');
    }

    public function scan(Request $request, TenantContext $context, AttendanceQrCredentialService $credentials, AttendanceService $attendance): RedirectResponse
    {
        return $this->recordScan($request, $context, $credentials, $attendance, false);
    }

    public function studentCheckIn(Request $request, TenantContext $context, AttendanceQrCredentialService $credentials, AttendanceService $attendance): RedirectResponse
    {
        return $this->recordScan($request, $context, $credentials, $attendance, true);
    }

    private function recordScan(Request $request, TenantContext $context, AttendanceQrCredentialService $credentials, AttendanceService $attendance, bool $selfOnly): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                $token = is_string($value) ? trim($value) : '';
                $segment = str_starts_with($token, 'http://') || str_starts_with($token, 'https://')
                    ? basename(parse_url($token, PHP_URL_PATH) ?: '')
                    : $token;
                if (! preg_match('/^[a-fA-F0-9]{64}$/', $segment)) {
                    $fail('The QR code is invalid.');
                }
            }],
        ]);
        $rawToken = trim((string) $data['token']);
        $token = str_starts_with($rawToken, 'http://') || str_starts_with($rawToken, 'https://')
            ? basename(parse_url($rawToken, PHP_URL_PATH) ?: '')
            : $rawToken;
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $credential = AttendanceQrCredential::query()->where('tenant_id', $tenant->id)
            ->where('token_hash', hash('sha256', strtolower($token)))->where('is_active', true)->firstOrFail();
        abort_unless(! $selfOnly || $credential->subject_type === 'student', 403);
        $now = CarbonImmutable::now($tenant->timezone ?: 'Asia/Karachi');
        $date = $now->toDateString();
        $session = $now->hour < 12 ? 'morning' : 'evening';
        $actor = $request->user();
        $membershipRole = $actor->tenants()->whereKey($tenant->id)->first()?->pivot?->role;
        $isTenantAdmin = in_array($membershipRole, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true);
        $isBranchAdmin = $membershipRole === Tenant::ROLE_BRANCH_ADMIN;

        if ($credential->subject_type === 'student') {
            $student = Student::query()->where('tenant_id', $tenant->id)->where('id', $credential->subject_id)->where('status', 'active')->firstOrFail();
            if ($selfOnly) {
                abort_unless((int) $student->user_id === (int) $actor->id, 403);
            } elseif ($isBranchAdmin) {
                abort_unless($actor->branch_id !== null && (int) $student->branch_id === (int) $actor->branch_id, 403);
            } elseif (! $isTenantAdmin) {
                abort_unless($this->assignedToClass($tenant, $actor, (int) $student->class_id), 403);
            }
            $existing = Attendance::query()->where('tenant_id', $tenant->id)->where('student_id', $student->id)
                ->where('class_id', $student->class_id)->whereDate('date', $date)->where('session', $session)->first();
            if ($existing) {
                return back()->with('success', $student->name.' was already checked in for '.$session.'.');
            }
            abort_unless($student->class_id !== null, 422, 'This student needs a class assignment before attendance can be recorded.');
            $attendance->saveStudentAttendance($tenant, $date, $session, [[
                'student_id' => (int) $student->id, 'class_id' => (int) $student->class_id,
                'section_id' => $student->section_id, 'status' => 'present', 'note' => 'QR check-in',
            ]], (int) $actor->id);
            $credential->update(['last_used_at' => now()]);
            return back()->with('success', $student->name.' checked in for '.$session.'.');
        }

        abort_unless($credential->subject_type === 'user', 404);
        $person = User::query()->findOrFail($credential->subject_id);
        abort_unless($tenant->users()->whereKey($person->id)->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->exists(), 404);
        if ($isBranchAdmin) {
            abort_unless($actor->branch_id !== null && (int) $person->branch_id === (int) $actor->branch_id, 403);
        } else {
            abort_unless($isTenantAdmin || (int) $person->id === (int) $actor->id, 403);
        }
        $existing = StaffAttendance::query()->where('tenant_id', $tenant->id)->where('user_id', $person->id)
            ->whereDate('date', $date)->where('session', $session)->first();
        if ($existing) {
            return back()->with('success', $person->name.' was already checked in for '.$session.'.');
        }
        $attendance->saveStaffAttendance($tenant, $date, $session, [[
            'user_id' => (int) $person->id, 'status' => 'present', 'note' => 'QR check-in',
            'role_snapshot' => $tenant->users()->whereKey($person->id)->value('role'),
        ]], (int) $actor->id);
        $credential->update(['last_used_at' => now()]);
        return back()->with('success', $person->name.' checked in for '.$session.'.');
    }

    private function assignedToClass(Tenant $tenant, User $teacher, int $classId): bool
    {
        if ($classId < 1) return false;
        $branchId = $teacher->branch_id;
        return DB::table('teacher_class as tc')->where('tc.tenant_id', $tenant->id)->where('tc.user_id', $teacher->id)->where('tc.class_id', $classId)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('classes')->whereColumn('classes.id', 'tc.class_id')->where('classes.tenant_id', $tenant->id)->when($branchId !== null, fn ($q) => $q->where('classes.branch_id', $branchId)))
            ->exists()
            || DB::table('timetable_slots as ts')->join('classes as cl', 'cl.id', '=', 'ts.class_id')->where('ts.tenant_id', $tenant->id)->where('ts.teacher_id', $teacher->id)->where('ts.class_id', $classId)->where('cl.tenant_id', $tenant->id)->when($branchId !== null, fn ($q) => $q->where('cl.branch_id', $branchId))->exists()
            || DB::table('courses as c')->join('classes as cl', 'cl.id', '=', 'c.class_id')->where('c.tenant_id', $tenant->id)->where('c.teacher_id', $teacher->id)->where('c.class_id', $classId)->where('cl.tenant_id', $tenant->id)->when($branchId !== null, fn ($q) => $q->where('cl.branch_id', $branchId))->exists();
    }
}
