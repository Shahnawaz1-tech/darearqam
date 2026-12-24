<?php

namespace App\Http\Controllers;

use App\Models\AttendanceQrCredential;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceQrCredentialService;
use App\Services\QrCheckInService;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
        $branchId = app(StudentAccess::class)->branchLimit($request->user());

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
                ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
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

    public function scanPage(Request $request, TenantContext $context, QrCheckInService $checkIn): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $search = trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:60']])['search'] ?? ''));

        return Inertia::render('admin/attendance/scan', [
            'scanUrl' => route('attendance.qr.scan'),
            'manualUrl' => route('attendance.qr.manual'),
            'search' => $search,
            'matches' => $checkIn->search($tenant, $request->user(), $search),
        ]);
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
        return back()->with('success', __('QR ID reissued. The previous card no longer works.'));
    }

    public function scan(Request $request, TenantContext $context, QrCheckInService $checkIn): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! preg_match('/^[A-Za-z0-9]{64}$/', $this->tokenFrom($value))) {
                    $fail(__('The QR code is invalid.'));
                }
            }],
        ]);
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $credential = AttendanceQrCredential::query()->where('tenant_id', $tenant->id)
            ->where('token_hash', hash('sha256', $this->tokenFrom($data['token'])))->where('is_active', true)->first();
        if ($credential === null || ! in_array($credential->subject_type, ['student', 'user'], true)) {
            throw ValidationException::withMessages(['token' => __('This card is not valid. It may have been replaced.')]);
        }

        $result = $credential->subject_type === 'student'
            ? $checkIn->student($tenant, $request->user(), (int) $credential->subject_id, 'QR check-in')
            : $checkIn->staff($tenant, $request->user(), (int) $credential->subject_id, 'QR check-in');
        $credential->update(['last_used_at' => now()]);

        return back()->with('scan', $result);
    }

    /** Record a person found by name, for a missing or unreadable card. */
    public function manual(Request $request, TenantContext $context, QrCheckInService $checkIn): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:student,staff'],
            'id' => ['required', 'integer', 'min:1'],
        ]);
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $note = 'Manual check-in at scanner';

        return back()->with('scan', $data['type'] === 'student'
            ? $checkIn->student($tenant, $request->user(), (int) $data['id'], $note)
            : $checkIn->staff($tenant, $request->user(), (int) $data['id'], $note));
    }

    /**
     * Self check-in is off: a person can read their own QR code anywhere,
     * so it does not show that they are at the madrasa.
     */
    public function studentCheckIn(): never
    {
        throw ValidationException::withMessages([
            'token' => __('Self check-in is not available. Show your ID card to the attendance operator.'),
        ]);
    }

    /** A card holds either the token itself or a verification link ending in it. */
    private function tokenFrom(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return str_starts_with($value, 'http://') || str_starts_with($value, 'https://')
            ? basename(parse_url($value, PHP_URL_PATH) ?: '')
            : $value;
    }
}
