<?php

namespace App\Http\Controllers;

use App\Models\MadrasaClass;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\SessionClock;
use App\Services\AttendanceQrCredentialService;
use App\Services\IdCards;
use App\Services\QrCheckInService;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceQrController extends Controller
{
    /** The ID cards of students or of teachers and staff. */
    public function index(Request $request, TenantContext $context, IdCards $cards): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $data = $request->validate([
            'type' => ['nullable', 'in:student,staff'],
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'person_id' => ['nullable', 'integer'],
        ]);
        $id = fn (string $name): ?int => isset($data[$name]) ? (int) $data[$name] : null;
        $branches = $cards->branchChoices($tenant, $request->user());
        $filters = [
            'type' => $data['type'] ?? 'student',
            'search' => trim($data['search'] ?? ''),
            'class_id' => $id('class_id'),
            'branch_id' => $branches->isEmpty() ? null : $id('branch_id'),
            'person_id' => $id('person_id'),
        ];
        $branchId = $cards->branchFor($request->user(), $filters['branch_id']);

        return Inertia::render('admin/attendance/id-cards', [
            'people' => $cards->page($tenant, $request->user(), $filters),
            'filters' => $filters,
            'classes' => MadrasaClass::active()
                ->where('tenant_id', $tenant->id)
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->orderBy('name')->get(['id', 'name']),
            'branches' => $branches,
            'school' => [
                'name' => $tenant->name,
                'phone' => $tenant->contact_phone,
                'address' => $tenant->address,
                'logo' => $tenant->logo_path ? asset('storage/'.$tenant->logo_path) : null,
            ],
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
        $member = $tenant->users()->whereKey($request->user()->id)->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->first();
        abort_unless($member !== null, 403);
        $credential = $credentials->issue((int) $tenant->id, 'user', (int) $request->user()->id);

        return Inertia::render('staff/id-card', [
            'idCard' => ['schoolName' => $tenant->name, 'name' => $request->user()->name, 'role' => $member->pivot->role,
                'qrSvg' => $credentials->svg($credentials->token($credential))],
        ]);
    }

    public function scanPage(Request $request, TenantContext $context, QrCheckInService $checkIn, AttendanceSettings $settings, SessionClock $clock): Response
    {
        $tenant = $context->current();
        $user = $request->user();
        abort_unless($tenant instanceof Tenant && $user instanceof User, 403);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:60'], ...$this->deskRules($settings)]);
        $search = trim($data['search'] ?? '');
        $desk = $this->desk($data, 'manual', $clock);
        $rules = $settings->all();
        $recordsStaff = Gate::allows('create', StaffAttendance::class);

        return Inertia::render('admin/attendance/scan', [
            'scanUrl' => route('attendance.qr.scan'),
            'manualUrl' => route('attendance.qr.manual'),
            'search' => $search,
            'matches' => $checkIn->search($tenant, $user, $search, $data['mode'] ?? null),
            'desk' => ['date' => $desk['date'], 'session' => $desk['session'], 'direction' => $desk['direction'], 'mode' => $data['mode'] ?? ''],
            'today' => $clock->today(),
            'sessions' => array_map(fn (array $session): array => [
                ...$session, 'state' => $desk['date'] === $clock->today() ? $clock->state([...$session, 'is_active' => true]) : 'open',
            ], $settings->options()),
            'may' => [
                'date' => $checkIn->maySetDate($user),
                'staff' => $recordsStaff && $rules['scan_staff'],
                'students' => $rules['scan_students'],
                'after_close' => $rules['scan_after_close'],
            ],
            'recent' => $checkIn->recent($user, $clock->today()),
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

    public function scan(Request $request, TenantContext $context, QrCheckInService $checkIn, AttendanceSettings $settings, SessionClock $clock): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:500', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! preg_match('/^[A-Za-z0-9]{64}$/', $this->tokenFrom($value))) {
                    $fail(__('The QR code is invalid.'));
                }
            }],
            ...$this->deskRules($settings),
        ]);
        $tenant = $context->current();
        $user = $request->user();
        abort_unless($tenant instanceof Tenant && $user instanceof User, 403);

        return back()->with('scan', $checkIn->card($tenant, $user, $this->tokenFrom($data['token']), $data['mode'] ?? null, $this->desk($data, 'card', $clock)));
    }

    /** Record a person found by name, for a missing or unreadable card. */
    public function manual(Request $request, TenantContext $context, QrCheckInService $checkIn, AttendanceSettings $settings, SessionClock $clock): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:student,staff'],
            'id' => ['required', 'integer', 'min:1'],
            ...$this->deskRules($settings),
        ]);
        $tenant = $context->current();
        $user = $request->user();
        abort_unless($tenant instanceof Tenant && $user instanceof User, 403);

        return back()->with('scan', $checkIn->person($tenant, $user, $data['type'], (int) $data['id'], $this->desk($data, 'manual', $clock)));
    }

    /** @return array<string, array<int, mixed>> What the desk is set to. Without a choice it records arrivals now. */
    private function deskRules(AttendanceSettings $settings): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'session' => ['nullable', Rule::in(array_column($settings->sessions(), 'key'))],
            'direction' => ['nullable', 'in:in,out'],
            'mode' => ['nullable', 'in:student,staff'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  'card'|'manual'  $method
     * @return array{date: string, session: string, direction: 'in'|'out', method: 'card'|'manual'}
     */
    private function desk(array $data, string $method, SessionClock $clock): array
    {
        return [
            'date' => $data['date'] ?? $clock->today(),
            'session' => $data['session'] ?? $clock->current()['key'] ?? AttendanceSettings::LEGACY,
            'direction' => ($data['direction'] ?? 'in') === 'out' ? 'out' : 'in',
            'method' => $method,
        ];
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
