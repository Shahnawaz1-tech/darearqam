<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Students\GenerateAdmissionNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStudentRequest;
use App\Http\Requests\Admin\UpdateStudentRequest;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentEnrollment;
use App\Models\StudentGuardian;
use App\Models\StudentSection;
use App\Models\StudentStatusHistory;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\StudentPlacements;
use App\Services\AccountSuspension;
use App\Services\ParentAccounts;
use App\Services\PasswordSetupLink;
use App\Services\StudentPlacementCapacity;
use App\Services\StudentRollNumberGenerator;
use App\Support\AccountProtection;
use App\Support\PhotoName;
use App\Support\StudentAccess;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StudentController extends Controller
{
    public function account(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);
        $data = $request->validate([
            'account' => ['required', Rule::in(['student', 'parent'])],
            'action' => ['required', Rule::in(['enable', 'disable', 'reset'])],
            // Which parent, for a student with more than one parent login.
            'guardian_id' => ['nullable', 'integer'],
        ]);

        $user = $data['account'] === 'student'
            ? $student->user
            : $student->guardians()->whereNotNull('user_id')->with('user')
                ->when(isset($data['guardian_id']), fn ($query) => $query->whereKey($data['guardian_id']))
                ->get()->pluck('user')->filter()->first();
        abort_unless($user instanceof User, 404, __('No linked login account was found.'));

        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant instanceof Tenant, 403);
        $sent = null;

        if ($data['action'] === 'reset') {
            if ($user->must_change_password && ! AccountProtection::isShared($user, $tenant)) {
                $sent = app(PasswordSetupLink::class)->send($user, $tenant->name);
            } else {
                // The holder already has a password of their own, so only their mailbox gets a link.
                try {
                    $emailStatus = Password::sendResetLink(['email' => $user->email]);
                } catch (Throwable) {
                    $emailStatus = null;
                }
                $sent = [
                    'email' => $user->email,
                    'sent' => $emailStatus === Password::RESET_LINK_SENT && config('mail.default') !== 'log',
                    'link' => null,
                ];
            }
        } else {
            // A login used in another madrasa is stopped here only, not switched off everywhere.
            if (AccountProtection::isShared($user, $tenant)) {
                $suspension = app(AccountSuspension::class);
                $data['action'] === 'enable'
                    ? $suspension->restore($user, $tenant, $request->user())
                    : $suspension->suspend($user, $tenant, $request->user(), null);
            } else {
                $user->forceFill(['is_active' => $data['action'] === 'enable'])->save();
                if ($data['action'] === 'enable') {
                    app(AccountSuspension::class)->restore($user, $tenant, $request->user());
                }
            }
        }

        StudentActivityLog::create([
            'student_id' => $student->id,
            'user_id' => $request->user()->id,
            'action' => 'student_account_'.$data['action'],
            'description' => ucfirst($data['account']).' login '.$data['action'].'d',
        ]);

        if ($data['action'] === 'reset') {
            Inertia::flash('admissionAccountSetupSent', ['student' => $student->name, 'accounts' => [$sent]]);

            return back();
        }

        return back()->with('success', __('Login account updated.'));
    }

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Student::class);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant instanceof Tenant, 403);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', app(TenantContext::class)->current()?->id)],
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', app(TenantContext::class)->current()?->id)],
            'section_id' => ['nullable', 'integer'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'admission_date_from' => ['nullable', 'date'],
            'admission_date_to' => ['nullable', 'date', 'after_or_equal:admission_date_from'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'status' => ['nullable', Rule::in(['active', 'pending_admission', 'inactive', 'suspended', 'transferred', 'graduated', 'dropped', 'withdrawn'])],
            'hifz' => ['nullable', Rule::in(['0', '1'])],
            'sort' => ['nullable', Rule::in(['name', 'admission_number', 'admission_date', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'trashed' => ['nullable', Rule::in(['0', '1'])],
            'student_id' => ['nullable', 'integer'],
            'student_id' => ['nullable', 'integer'],
        ]);

        // Archive and restore are reserved for the owner and admin.
        $canArchive = $request->user()->isMadrasaAdmin();
        $showArchived = ($filters['trashed'] ?? '0') === '1';
        abort_if($showArchived && ! $canArchive, 403);

        $studentQuery = app(StudentAccess::class)->scope(Student::query(), $request->user());
        if ($showArchived) {
            $studentQuery->onlyTrashed();
        }
        $studentQuery
            ->with(['class:id,name', 'section:id,name', 'user:id,email,is_active,avatar_path', 'guardians.user:id,name,email,is_active']);

        if (($filters['search'] ?? '') !== '') {
            $search = $filters['search'];

            $studentQuery->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('roll_number', 'like', "%{$search}%")
                ->orWhere('admission_number', 'like', "%{$search}%")
                ->orWhere('registration_number', 'like', "%{$search}%")
                ->orWhere('father_name', 'like', "%{$search}%"));
        }

        if (isset($filters['class_id'])) {
            $studentQuery->where('class_id', $filters['class_id']);
        }
        if (isset($filters['branch_id'])) {
            $studentQuery->where('branch_id', $filters['branch_id']);
        }
        if (isset($filters['academic_session_id'])) {
            $studentQuery->where('academic_session_id', $filters['academic_session_id']);
        }

        if (isset($filters['status'])) {
            $studentQuery->where('status', $filters['status']);
        }

        if (isset($filters['section_id'])) {
            $studentQuery->where('section_id', $filters['section_id']);
        }

        if (isset($filters['academic_year'])) {
            $studentQuery->where('academic_year', $filters['academic_year']);
        }

        if (isset($filters['gender'])) {
            $studentQuery->where('gender', $filters['gender']);
        }

        if (isset($filters['admission_date_from'])) {
            $studentQuery->whereDate('admission_date', '>=', $filters['admission_date_from']);
        }

        if (isset($filters['admission_date_to'])) {
            $studentQuery->whereDate('admission_date', '<=', $filters['admission_date_to']);
        }

        if (isset($filters['hifz'])) {
            $studentQuery->whereHas('hifzEnrollment', fn ($query) => $query
                ->where('hifz_program', $filters['hifz'] === '1'));
        }

        $sort = $filters['sort'] ?? 'admission_number';
        $direction = $filters['direction'] ?? 'asc';
        $sortColumns = [
            'name' => 'name',
            'admission_number' => 'admission_number',
            'admission_date' => 'admission_date',
            'created_at' => 'created_at',
        ];
        $studentQuery
            ->orderBy($sortColumns[$sort], $direction)
            ->orderBy('id');
        // Logins whose access to this madrasa was stopped.
        $stopped = PlatformDatabase::table('tenant_user')->where('tenant_id', $tenant->id)->whereNotNull('suspended_at')->pluck('role', 'user_id');
        $students = $studentQuery
            ->paginate(25)
            ->withQueryString()
            ->through(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'admission_number' => $s->admission_number,
                'father_name' => $s->father_name,
                'roll_number' => $s->roll_number,
                'status' => $s->status,
                'gender' => $s->gender,
                'academic_year' => $s->academic_year,
                'class' => $s->class ? ['id' => $s->class->id, 'name' => $s->class->name] : null,
                'admitted_at' => $s->admission_date?->toDateString(),
                'deleted_at' => $s->deleted_at?->toIso8601String(),
                'section' => $s->section?->name,
                'photo_url' => $s->photoUrl(),
                'student_login' => $s->user ? ['email' => $s->user->email, 'active' => $s->user->is_active && ! $stopped->has($s->user_id)] : null,
                'parent_login' => $s->guardians->firstWhere('is_primary', true)?->user
                    ? ['email' => $s->guardians->firstWhere('is_primary', true)->user->email, 'active' => $s->guardians->firstWhere('is_primary', true)->user->is_active && ! $stopped->has($s->guardians->firstWhere('is_primary', true)->user_id)]
                    : null,
            ]);

        $academicSessions = AcademicSession::active()->orderByDesc('is_current')->orderByDesc('starts_at')
            ->get(['id', 'name', 'code', 'is_active', 'is_current', 'admissions_open_at', 'admissions_close_at']);
        $currentAcademicSession = $academicSessions->firstWhere('is_current', true);
        $admissionWindowOpen = $currentAcademicSession?->admissionsAreOpen() ?? false;
        $classes = MadrasaClass::query()
            ->when($request->user()->isBranchAdmin(), function ($query) use ($request): void {
                $query->where('branch_id', app(StudentAccess::class)->branchLimit($request->user()) ?? 0);
            })
            ->select(['id', 'name', 'is_active', 'academic_session_id', 'session', 'branch_id', 'capacity'])
            ->with(['academicSession:id,name', 'academicSessions:id', 'assignedSubjects:id,name'])
            ->withCount(['students' => fn ($query) => app(StudentAccess::class)->scope($query, $request->user())])
            ->withCount([
                'students as active_students_count' => fn ($query) => app(StudentAccess::class)->scope($query, $request->user())->where('status', 'active'),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (MadrasaClass $class) use ($academicSessions): array {
                $matchingSession = $class->academicSession ?? $academicSessions->first(fn (AcademicSession $session) => $session->name === $class->session || $session->code === $class->session);

                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'is_active' => $class->is_active,
                    'branch_id' => $class->branch_id,
                    'capacity' => $class->capacity,
                    'students_count' => $class->students_count,
                    'active_students_count' => $class->active_students_count,
                    'available_capacity' => $class->capacity === null ? null : max(0, $class->capacity - $class->active_students_count),
                    'academic_session_id' => $matchingSession?->id,
                    'academic_session_ids' => $class->academicSessions->pluck('id')->push($class->academic_session_id)->push($matchingSession?->id)->filter()->unique()->values(),
                    'session' => $matchingSession?->name ?? $class->session,
                    'subjects' => $class->assignedSubjects->map(fn (Subject $subject) => ['id' => $subject->id, 'name' => $subject->name])->values(),
                ];
            })
            ->values();

        $authorizedBranchId = app(StudentAccess::class)->branchLimit($request->user());
        $branches = Branch::query()
            ->when($authorizedBranchId !== null, fn ($query) => $query->whereKey($authorizedBranchId))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Branch $branch) => ['id' => $branch->id, 'name' => $branch->name])->values();
        $sections = StudentSection::query()
            ->when($authorizedBranchId !== null, fn ($query) => app(StudentAccess::class)->scopeSections($query, (int) $authorizedBranchId))
            ->withCount(['students as active_students_count' => fn ($query) => $query->where('status', 'active')])
            // In the order they fill up at admission.
            ->where('is_active', true)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['id', 'name', 'class_id', 'branch_id', 'capacity'])
            ->map(fn (StudentSection $section) => ['id' => $section->id, 'name' => $section->name, 'class_id' => $section->class_id, 'branch_id' => $section->branch_id, 'capacity' => $section->capacity, 'active_students_count' => $section->active_students_count])->values();
        $teacherClassAssignments = DB::table('teacher_class')->where('tenant_id', $tenant->id)->get(['user_id', 'class_id'])->groupBy('user_id');
        $teachers = $tenant->users()
            ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($authorizedBranchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $authorizedBranchId))
            ->orderBy('users.name')->get(['users.id', 'users.name'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'class_ids' => ($teacherClassAssignments->get($user->id) ?? collect())->pluck('class_id')->map(fn ($id) => (int) $id)->values(),
            ])->values();

        $admissionStudent = null;
        if (! empty($filters['student_id'])) {
            $record = Student::query()->with(['user', 'guardians', 'subjects:id'])->findOrFail((int) $filters['student_id']);
            Gate::authorize('update', $record);
            $guardian = $record->guardians->firstWhere('is_primary', true) ?? $record->guardians->first();
            // What the family asked for fills the form; the office still chooses.
            $wanted = $record->status === 'pending_admission' && $record->class_id === null
                ? AdmissionApplication::query()->where('student_id', $record->id)->latest('id')->first(['id', 'class_id', 'section_id'])
                : null;
            $admissionStudent = [
                'id' => $record->id,
                'admission_number' => $record->admission_number,
                'name' => $record->name,
                'father_name' => $record->father_name ?? '',
                'class_id' => (string) ($record->class_id ?? $wanted->class_id ?? ''),
                'roll_number' => $record->roll_number ?? '',
                'gender' => $record->gender ?? '',
                'status' => $record->status,
                'admission_date' => $record->admission_date?->toDateString() ?? ($wanted === null ? '' : app(TenantContext::class)->today()->toDateString()),
                'session' => $record->session ?? '',
                'academic_session_id' => (string) ($record->academic_session_id ?? ''),
                'branch_id' => (string) ($record->branch_id ?? ''),
                'section_id' => (string) ($record->section_id ?? $wanted->section_id ?? ''),
                'assigned_teacher_id' => (string) ($record->assigned_teacher_id ?? ''),
                'date_of_birth' => $record->date_of_birth?->toDateString() ?? '',
                'phone' => $record->phone ?? '',
                'email' => $record->user?->email ?? $record->email ?? '',
                'address' => $record->address ?? '',
                'previous_school' => $record->previous_school ?? '',
                'requested_class' => $record->requested_class ?? $record->class?->name ?? '',
                'admission_approved' => $record->admission_approved === null ? '' : ($record->admission_approved ? '1' : '0'),
                'mother_name' => $record->mother_name ?? '',
                'b_form' => $record->b_form ?? '',
                'distinguishing_mark' => $record->distinguishing_mark ?? '',
                'study_program' => $record->study_program ?? '',
                'department' => $record->department ?? '',
                'previous_class' => $record->previous_class ?? '',
                'academic_qualification' => $record->academic_qualification ?? '',
                'city' => $record->city ?? '',
                'district' => $record->district ?? '',
                'has_two_photos' => $record->has_two_photos ? '1' : '0',
                'has_b_form_copy' => $record->has_b_form_copy ? '1' : '0',
                'has_father_cnic_copy' => $record->has_father_cnic_copy ? '1' : '0',
                'has_previous_certificate' => $record->has_previous_certificate ? '1' : '0',
                'monthly_fee' => (string) ($record->monthly_fee ?? ''),
                'parent_declaration_accepted' => $record->parent_declaration_accepted ? '1' : '0',
                'parent_signature_name' => $record->parent_signature_name ?? '',
                'declaration_date' => $record->declaration_date?->toDateString() ?? '',
                'admission_approved_by' => $record->admission_approved_by ?? '',
                'madrasa_stamp_present' => $record->madrasa_stamp_present ? '1' : '0',
                'guardian_name' => $guardian?->name ?? '',
                'guardian_relationship' => $guardian?->relationship ?? '',
                'guardian_phone' => $guardian?->phone ?? '',
                'guardian_email' => $guardian?->email ?? '',
                'guardian_address' => $guardian?->address ?? '',
                'emergency_contact' => $guardian?->emergency_contact ?? $record->emergency_contact ?? '',
                'guardian_whatsapp' => $guardian?->whatsapp_number ?? '',
                'can_receive_attendance_alerts' => $guardian?->can_receive_attendance_alerts ? '1' : '0',
                'guardian_cnic' => $guardian?->cnic ?? '',
                'guardian_occupation' => $guardian?->occupation ?? '',
                'create_student_account' => $record->user ? '1' : '0',
                'create_parent_account' => '',
                'subject_ids' => $record->subjects->pluck('id')->map(fn ($id) => (string) $id)->all(),
                'previous_session' => $record->previous_session ?? '',
                'previous_registration_number' => $record->previous_registration_number ?? '',
                'date_of_leaving' => $record->date_of_leaving?->toDateString() ?? '',
                'leaving_reason' => $record->leaving_reason ?? '',
            ];
        }

        return Inertia::render('admin/students', [
            'students' => $students,
            'classes' => $classes,
            'academicSessions' => $academicSessions,
            'currentAcademicSessionId' => $currentAcademicSession?->id,
            'admissionReady' => $currentAcademicSession !== null && $admissionWindowOpen && $classes->contains(fn (array $class): bool => $class['is_active'] && collect($class['academic_session_ids'])->contains($currentAcademicSession->id)),
            'admissionWindowOpen' => $admissionWindowOpen,
            // Why the form is not open, and where the dates can be changed.
            'admissionWindow' => $currentAcademicSession === null ? null : [
                'session_name' => $currentAcademicSession->name,
                'opens_at' => $currentAcademicSession->admissions_open_at?->toDateString(),
                'closes_at' => $currentAcademicSession->admissions_close_at?->toDateString(),
                'upcoming' => ! $admissionWindowOpen && $currentAcademicSession->admissions_open_at?->toDateString() > app(TenantContext::class)->today()->toDateString(),
                'edit_url' => $request->user()->isMadrasaAdmin() ? route('admin.academic-sessions.edit', $currentAcademicSession, false) : null,
            ],
            'branches' => $branches,
            'sections' => $sections,
            'teachers' => $teachers,
            'canManageStudents' => Gate::allows('create', Student::class),
            'canOverrideCapacity' => $request->user()->isMadrasaAdmin(),
            'canArchive' => $canArchive,
            'admissionStudent' => $admissionStudent,
            // By session, for the head of the admission form. The number itself is given when the form is saved.
            'nextAdmissionNumbers' => $request->routeIs('admin.admission.create') && Gate::allows('create', Student::class)
                ? $academicSessions->mapWithKeys(fn (AcademicSession $session): array => [$session->id => app(GenerateAdmissionNumber::class)->next($tenant, $session->name)])
                : null,
            'overview' => [
                'total_students' => app(StudentAccess::class)->scope(Student::query(), $request->user())->count(),
                'active_students' => app(StudentAccess::class)->scope(Student::query(), $request->user())->where('status', 'active')->count(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'branch_id' => isset($filters['branch_id']) ? (string) $filters['branch_id'] : '',
                'section_id' => isset($filters['section_id']) ? (string) $filters['section_id'] : '',
                'academic_session_id' => isset($filters['academic_session_id']) ? (string) $filters['academic_session_id'] : '',
                'status' => $filters['status'] ?? '',
                'section_id' => $filters['section_id'] ?? '',
                'academic_year' => $filters['academic_year'] ?? '',
                'admission_date_from' => $filters['admission_date_from'] ?? '',
                'admission_date_to' => $filters['admission_date_to'] ?? '',
                'gender' => $filters['gender'] ?? '',
                'hifz' => $filters['hifz'] ?? '',
                'sort' => $sort,
                'direction' => $direction,
                'trashed' => $filters['trashed'] ?? '0',
            ],
        ]);
    }

    public function edit(Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);

        return to_route('admin.admission.create', ['student_id' => $student->id]);
    }

    public function store(StoreStudentRequest $request, TenantContext $tenantContext, GenerateAdmissionNumber $generator): RedirectResponse
    {
        Gate::authorize('create', Student::class);
        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);
        $validated = $request->validated();
        if (! empty($validated['class_id'])) {
            $selectedClass = MadrasaClass::findOrFail($validated['class_id']);
            if (empty($validated['academic_session_id']) && $selectedClass->academic_session_id !== null) {
                $validated['academic_session_id'] = $selectedClass->academic_session_id;
            }
        }
        if (! empty($validated['academic_session_id'])) {
            $academicSession = AcademicSession::findOrFail($validated['academic_session_id']);
            $validated['academic_year'] = $academicSession->name;
            $validated['session'] = $academicSession->name;
        } elseif (! empty($validated['academic_year']) || ! empty($validated['session'])) {
            $academicName = $validated['academic_year'] ?? $validated['session'];
            $academicSession = AcademicSession::query()->where(function ($query) use ($academicName): void {
                $query->where('name', $academicName)->orWhere('code', $academicName);
            })->first();
            if ($academicSession !== null) {
                $validated['academic_session_id'] = $academicSession->id;
            }
        }
        $photo = $request->file('photo');

        $photoPath = $photo?->storeAs("tenants/{$tenant->id}/students/photos", PhotoName::make($photo->extension()), 'private');

        /** @var list<User> $newLogins */
        $newLogins = [];
        $parentInvited = false;
        try {
            DB::transaction(function () use ($tenant, $validated, $photoPath, $request, $generator, &$newLogins, &$parentInvited): void {
                $branchId = $request->user()->isBranchAdmin()
                    ? app(StudentAccess::class)->authorizedBranchId($request->user())
                    : ($validated['branch_id'] ?? null);
                if (($validated['status'] ?? 'active') === 'active' && isset($validated['class_id'])) {
                    $place = [(int) $validated['class_id'], isset($validated['section_id']) ? (int) $validated['section_id'] : null];
                    $override = (bool) ($validated['capacity_override'] ?? false);
                    if ($request->boolean('admission_mode')) {
                        $validated['section_id'] = app(StudentPlacementCapacity::class)->takePlace(...$place, branchId: $branchId === null ? null : (int) $branchId, override: $override);
                    } else {
                        app(StudentPlacementCapacity::class)->ensureAvailable(...$place, override: $override);
                    }
                }

                $createStudentAccount = (bool) ($validated['create_student_account'] ?? false);
                $createParentAccount = (bool) ($validated['create_parent_account'] ?? false);
                $guardianEmail = Str::lower((string) ($validated['existing_parent_email'] ?? $validated['guardian_email'] ?? ''));
                if ($createParentAccount && $guardianEmail === '') {
                    abort(422, __('An email address is required to create a parent login.'));
                }

                $studentData = collect($validated)->except([
                    'guardian_whatsapp', 'can_receive_attendance_alerts', 'guardian_cnic', 'guardian_occupation',
                    'create_student_account', 'create_parent_account', 'existing_parent_email',
                    'subject_ids', 'capacity_override',
                ])->all();
                $studentData['roll_number'] = filled($validated['roll_number'] ?? null)
                    ? $this->uniqueRollNumber($tenant, $validated['roll_number'])
                    : (isset($validated['class_id'], $validated['academic_session_id'])
                        ? app(StudentRollNumberGenerator::class)->next($tenant, (int) $validated['class_id'], (int) $validated['academic_session_id'])
                        : $this->uniqueRollNumber($tenant, null));
                $student = Student::create([
                    ...$studentData,
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branchId,
                    'admission_number' => $generator->handle($tenant, $validated['academic_year'] ?? $validated['session'] ?? null),
                    'photo' => $photoPath,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);

                StudentStatusHistory::create([
                    'student_id' => $student->id,
                    'previous_status' => null,
                    'new_status' => $student->status,
                    'reason' => 'Student admission created',
                    'changed_by' => $request->user()->id,
                ]);

                if ($student->class_id && $student->academic_year) {
                    $enrollment = StudentEnrollment::create([
                        'student_id' => $student->id,
                        'class_id' => $student->class_id,
                        'section_id' => $student->section_id,
                        'branch_id' => $student->branch_id,
                        'academic_year' => $student->academic_year,
                        'academic_session_id' => $student->academic_session_id,
                        'started_at' => $student->admission_date ?? now()->toDateString(),
                        'status' => 'active',
                        'created_by' => $request->user()->id,
                    ]);
                    app(StudentPlacements::class)->admitted($student, $enrollment, $request->user());
                }

                $subjectIds = collect($validated['subject_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->filter();
                if ($subjectIds->isNotEmpty()) {
                    $validSubjectIds = $subjectIds
                        ->filter(fn ($subjectId) => DB::table('class_subject')
                            ->where('tenant_id', $tenant->id)
                            ->where('class_id', $student->class_id)
                            ->where('subject_id', $subjectId)
                            ->exists())
                        ->unique()
                        ->values();
                    DB::table('student_subject')->where('tenant_id', $tenant->id)->where('student_id', $student->id)->delete();
                    foreach ($validSubjectIds as $subjectId) {
                        DB::table('student_subject')->insert([
                            'tenant_id' => $tenant->id,
                            'student_id' => $student->id,
                            'subject_id' => $subjectId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                $parentUser = null;
                if ($guardianEmail !== '') {
                    $parent = app(ParentAccounts::class)->forGuardian(
                        $tenant,
                        $guardianEmail,
                        $validated['guardian_name'] ?? $validated['father_name'] ?? 'Parent',
                        $validated['guardian_phone'] ?? null,
                        $createParentAccount,
                        $request->user(),
                    );
                    $parentUser = $parent['login'];
                    $parentInvited = $parent['invited'];
                    if ($parent['created'] && $parentUser !== null) {
                        $newLogins[] = $parentUser;
                    }
                }

                $guardianName = $validated['guardian_name'] ?? $validated['father_name'] ?? null;
                if ($guardianName || ! empty($validated['guardian_phone']) || $guardianEmail !== '') {
                    StudentGuardian::create([
                        'tenant_id' => $tenant->id,
                        'student_id' => $student->id,
                        'user_id' => $parentUser?->id,
                        'name' => $guardianName ?: 'Parent / Guardian',
                        'relationship' => $validated['guardian_relationship'] ?? 'Guardian',
                        'phone' => $validated['guardian_phone'] ?? null,
                        'email' => $guardianEmail ?: null,
                        'address' => $validated['guardian_address'] ?? $validated['address'] ?? null,
                        'whatsapp_number' => $validated['guardian_whatsapp'] ?? null,
                        'cnic' => $validated['guardian_cnic'] ?? null,
                        'occupation' => $validated['guardian_occupation'] ?? null,
                        'emergency_contact' => $validated['emergency_contact'] ?? null,
                        'is_primary' => true,
                        'can_receive_fee_alerts' => true,
                        'can_receive_attendance_alerts' => (bool) ($validated['can_receive_attendance_alerts'] ?? false),
                    ]);
                }

                if ($createStudentAccount) {
                    abort_if($student->user_id !== null, 422, __('This student already has a login account.'));
                    $username = Str::lower((string) $validated['email']);
                    $studentUser = User::create([
                        'name' => $student->name,
                        'email' => $username,
                        'password' => Str::password(32),
                    ]);
                    $studentUser->forceFill([
                        'email_verified_at' => now(),
                        'is_active' => true,
                        'must_change_password' => true,
                    ])->save();
                    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
                    $student->update(['user_id' => $studentUser->id]);
                    $newLogins[] = $studentUser;
                }

                StudentActivityLog::create([
                    'student_id' => $student->id,
                    'user_id' => $request->user()->id,
                    'action' => 'admission_created',
                    'description' => 'Student admission was created',
                ]);
            });
        } catch (Throwable $exception) {
            if ($photoPath !== null) {
                Storage::disk('private')->delete($photoPath);
            }

            throw $exception;
        }

        if ($newLogins !== []) {
            Inertia::flash('admissionAccountSetupSent', [
                'student' => $validated['name'],
                'accounts' => array_map(fn (User $login): array => app(PasswordSetupLink::class)->send($login, $tenant->name), $newLogins),
            ]);
        }

        $message = $parentInvited
            ? __('Student admitted. The parent was invited and sees this child after accepting.')
            : __('Student admitted successfully.');

        if ($request->boolean('admission_mode')) {
            return to_route('admin.students.index')->with('success', $message);
        }

        return back()->with('success', $message);
    }

    public function update(
        UpdateStudentRequest $request,
        Student $student,
        GenerateAdmissionNumber $admissionNumberGenerator,
        StudentRollNumberGenerator $rollNumberGenerator,
    ): RedirectResponse {
        Gate::authorize('update', $student);
        $validated = $request->validated();
        if ($request->boolean('admission_mode') && $student->status === 'pending_admission') {
            // Completing the admission form activates the same linked record used by
            // the student's login, so the dashboard can show the assigned placement.
            $validated['status'] = 'active';
        }
        if (! empty($validated['academic_session_id'])) {
            $academicSession = AcademicSession::findOrFail($validated['academic_session_id']);
            $validated['academic_year'] = $academicSession->name;
            $validated['session'] = $academicSession->name;
        } elseif (! empty($validated['academic_year']) || ! empty($validated['session'])) {
            $academicName = $validated['academic_year'] ?? $validated['session'];
            $academicSession = AcademicSession::query()->where(function ($query) use ($academicName): void {
                $query->where('name', $academicName)->orWhere('code', $academicName);
            })->first();
            if ($academicSession !== null) {
                $validated['academic_session_id'] = $academicSession->id;
            }
        }
        if ($request->user()->isBranchAdmin()) {
            $validated['branch_id'] = app(StudentAccess::class)->authorizedBranchId($request->user());
        }
        $oldStatus = $student->status;
        $oldPhoto = $student->photo;
        $oldClassId = $student->class_id;
        $oldSectionId = $student->section_id;
        $oldAcademicYear = $student->academic_year;
        $oldAcademicSessionId = $student->academic_session_id;
        $photo = $request->file('photo');

        $photoPath = $photo?->storeAs("tenants/{$student->tenant_id}/students/photos", PhotoName::make($photo->extension()), 'private');
        /** @var list<User> $newLogins */
        $newLogins = [];
        $parentInvited = false;

        try {
            DB::transaction(function () use ($student, $validated, $photoPath, $oldPhoto, $oldStatus, $oldClassId, $oldSectionId, $oldAcademicYear, $oldAcademicSessionId, $request, $admissionNumberGenerator, $rollNumberGenerator, &$newLogins, &$parentInvited): void {
                if (
                    $request->boolean('admission_mode')
                    && $oldStatus === 'pending_admission'
                    && filled($validated['class_id'] ?? null)
                    && filled($validated['academic_session_id'] ?? null)
                ) {
                    $tenant = Tenant::query()->findOrFail($student->tenant_id);
                    if (! filled($student->roll_number)) {
                        $validated['roll_number'] = $rollNumberGenerator->next(
                            $tenant,
                            (int) $validated['class_id'],
                            (int) $validated['academic_session_id'],
                        );
                    }
                    if (! filled($student->admission_number)) {
                        $validated['admission_number'] = $admissionNumberGenerator->handle($tenant, $validated['academic_year'] ?? null);
                    }
                }

                $targetStatus = $validated['status'] ?? $student->status;
                $targetClassId = isset($validated['class_id']) ? (int) $validated['class_id'] : null;
                $targetSectionId = isset($validated['section_id']) ? (int) $validated['section_id'] : null;
                $onForm = $request->boolean('admission_mode');
                if ($onForm && $targetSectionId === null && $oldSectionId !== null && $targetClassId === (int) $oldClassId) {
                    // Left open for a student who already has one: the section stays.
                    $targetSectionId = $validated['section_id'] = (int) $oldSectionId;
                }
                if (
                    $targetStatus === 'active'
                    && $targetClassId !== null
                    && ($oldStatus !== 'active'
                        || $targetClassId !== (int) $oldClassId
                        || $targetSectionId !== (int) $oldSectionId)
                ) {
                    $override = (bool) ($validated['capacity_override'] ?? false);
                    $branchId = $validated['branch_id'] ?? $student->branch_id;
                    if ($onForm) {
                        $validated['section_id'] = app(StudentPlacementCapacity::class)
                            ->takePlace($targetClassId, $targetSectionId, $branchId === null ? null : (int) $branchId, (int) $student->id, $override);
                    } else {
                        app(StudentPlacementCapacity::class)->ensureAvailable($targetClassId, $targetSectionId, (int) $student->id, $override);
                    }
                }

                $studentData = collect($validated)->except([
                    'guardian_whatsapp', 'can_receive_attendance_alerts', 'guardian_cnic', 'guardian_occupation', 'guardian_name',
                    'guardian_relationship', 'guardian_phone', 'guardian_email', 'guardian_address',
                    'emergency_contact', 'create_student_account', 'create_parent_account', 'existing_parent_email',
                    'subject_ids', 'capacity_override',
                ])->all();
                $student->update([
                    ...$studentData,
                    'photo' => $photoPath ?? $oldPhoto,
                    'updated_by' => $request->user()->id,
                ]);

                if (
                    (bool) ($validated['create_student_account'] ?? false)
                    && $student->user_id === null
                ) {
                    $username = Str::lower((string) $validated['email']);
                    $studentUser = User::create([
                        'name' => $student->name,
                        'email' => $username,
                        'password' => Str::password(32),
                    ]);
                    $studentUser->forceFill([
                        'email_verified_at' => now(),
                        'is_active' => true,
                        'must_change_password' => true,
                    ])->save();
                    $student->tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
                    $student->update(['user_id' => $studentUser->id]);
                    $newLogins[] = $studentUser;
                }

                $guardianData = [
                    'name' => $validated['guardian_name'] ?? '',
                    'relationship' => $validated['guardian_relationship'] ?? 'Guardian',
                    'phone' => $validated['guardian_phone'] ?? null,
                    'email' => $validated['guardian_email'] ?? null,
                    'address' => $validated['guardian_address'] ?? null,
                    'whatsapp_number' => $validated['guardian_whatsapp'] ?? null,
                    'can_receive_attendance_alerts' => (bool) ($validated['can_receive_attendance_alerts'] ?? false),
                    'cnic' => $validated['guardian_cnic'] ?? null,
                    'occupation' => $validated['guardian_occupation'] ?? null,
                    'emergency_contact' => $validated['emergency_contact'] ?? null,
                ];
                $primaryGuardian = $student->guardians()->where('is_primary', true)->first();
                if ($primaryGuardian !== null) {
                    $primaryGuardian->update($guardianData);
                } elseif (collect($guardianData)->except('can_receive_attendance_alerts')->contains(fn ($value) => $value !== null && $value !== '')) {
                    StudentGuardian::create([
                        ...$guardianData,
                        'tenant_id' => $student->tenant_id,
                        'student_id' => $student->id,
                        'is_primary' => true,
                        'can_receive_fee_alerts' => true,
                        'can_receive_attendance_alerts' => (bool) ($validated['can_receive_attendance_alerts'] ?? false),
                    ]);
                }

                $guardianEmail = Str::lower((string) ($validated['existing_parent_email'] ?? $validated['guardian_email'] ?? ''));
                $guardian = $student->guardians()->where('is_primary', true)->first();
                if (
                    (bool) ($validated['create_parent_account'] ?? false)
                    && $guardianEmail !== ''
                    && $guardian !== null
                    && $guardian->user_id === null
                ) {
                    $parent = app(ParentAccounts::class)->forGuardian(
                        Tenant::query()->findOrFail($student->tenant_id),
                        $guardianEmail,
                        $guardian->name ?: ($student->father_name ?? 'Parent'),
                        $guardian->phone,
                        true,
                        $request->user(),
                    );
                    $parentInvited = $parent['invited'];
                    if ($parent['login'] !== null) {
                        $guardian->update(['user_id' => $parent['login']->id]);
                        if ($parent['created']) {
                            $newLogins[] = $parent['login'];
                        }
                    }
                }

                if ($oldStatus !== $student->status) {
                    StudentStatusHistory::create([
                        'student_id' => $student->id,
                        'previous_status' => $oldStatus,
                        'new_status' => $student->status,
                        'reason' => 'Student status updated',
                        'changed_by' => $request->user()->id,
                    ]);
                }

                $academicChanged = (int) ($oldAcademicSessionId ?? 0) !== (int) ($student->academic_session_id ?? 0)
                    || (string) ($oldAcademicYear ?? '') !== (string) ($student->academic_year ?? '');
                $classChanged = (int) ($oldClassId ?? 0) !== (int) ($student->class_id ?? 0);

                if (($academicChanged || $classChanged) && $student->class_id && $student->academic_year) {
                    $startedAt = $student->admission_date?->toDateString() ?? now()->toDateString();
                    $closeStatus = $academicChanged ? 'promoted' : 'transferred';

                    StudentEnrollment::query()
                        ->where('student_id', $student->id)
                        ->where('status', 'active')
                        ->get()
                        ->each(fn (StudentEnrollment $enrollment) => $enrollment->update([
                            'status' => $closeStatus,
                            'ended_at' => $startedAt,
                        ]));

                    $earlier = StudentEnrollment::where('student_id', $student->id)
                        ->where('academic_year', $student->academic_year)
                        ->where('class_id', $student->class_id)
                        ->first();

                    abort_if($earlier !== null && $oldStatus !== 'pending_admission', 422, __('This student already has an enrollment for the target class and academic year.'));

                    // Someone who left and is admitted again to the same class goes on in it.
                    $earlier !== null ? $earlier->update([
                        'section_id' => $student->section_id,
                        'branch_id' => $student->branch_id,
                        'academic_session_id' => $student->academic_session_id,
                        'status' => 'active',
                        'ended_at' => null,
                    ]) : StudentEnrollment::create([
                        'student_id' => $student->id,
                        'class_id' => $student->class_id,
                        'section_id' => $student->section_id,
                        'branch_id' => $student->branch_id,
                        'academic_year' => $student->academic_year,
                        'academic_session_id' => $student->academic_session_id,
                        'started_at' => $startedAt,
                        'status' => 'active',
                        'created_by' => $request->user()->id,
                    ]);
                }
                app(StudentPlacements::class)->follow($student, [
                    'status' => $oldStatus,
                    'session' => $oldAcademicSessionId === null ? null : (int) $oldAcademicSessionId,
                    'class' => $oldClassId === null ? null : (int) $oldClassId,
                    'section' => $oldSectionId === null ? null : (int) $oldSectionId,
                ], $request->user());

                $subjectIds = collect($validated['subject_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->filter();
                $validSubjectIds = $subjectIds
                    ->filter(fn ($subjectId) => DB::table('class_subject')
                        ->where('tenant_id', $student->tenant_id)
                        ->where('class_id', $student->class_id)
                        ->where('subject_id', $subjectId)
                        ->exists())
                    ->unique()
                    ->values();
                DB::table('student_subject')->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->delete();
                foreach ($validSubjectIds as $subjectId) {
                    DB::table('student_subject')->insert([
                        'tenant_id' => $student->tenant_id,
                        'student_id' => $student->id,
                        'subject_id' => $subjectId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                StudentActivityLog::create([
                    'student_id' => $student->id,
                    'user_id' => $request->user()->id,
                    'action' => 'student_updated',
                    'description' => 'Student information was updated',
                ]);
            });
        } catch (Throwable $exception) {
            if ($photoPath !== null) {
                Storage::disk('private')->delete($photoPath);
            }

            throw $exception;
        }

        if ($photoPath !== null && $oldPhoto !== null) {
            Storage::disk('private')->delete($oldPhoto);
            Storage::disk('public')->delete($oldPhoto);
        }

        if ($newLogins !== []) {
            Inertia::flash('admissionAccountSetupSent', [
                'student' => $student->name,
                'accounts' => array_map(fn (User $login): array => app(PasswordSetupLink::class)->send($login, (string) $student->tenant?->name), $newLogins),
            ]);
        }

        if ($request->boolean('admission_mode')) {
            $message = $parentInvited
                ? __('Student admitted. The parent was invited and sees this child after accepting.')
                : __('Student admission details updated.');
            // An admission that began with an application goes on there: fee and confirmation.
            $application = $oldStatus === 'pending_admission' && $student->status === 'active'
                ? AdmissionApplication::query()->where('student_id', $student->id)->latest('id')->first()
                : null;

            return $application !== null && Gate::allows('view', $application)
                ? to_route('admin.admission-applications.show', $application)->with('success', $message)
                : to_route('admin.students.index')->with('success', $message);
        }

        return back()->with('success', __('Student updated.'));
    }

    public function destroy(Student $student): RedirectResponse
    {
        Gate::authorize('delete', $student);
        StudentActivityLog::create([
            'student_id' => $student->id,
            'user_id' => request()->user()->id,
            'action' => 'student_archived',
            'description' => 'Student record was archived',
        ]);
        $student->delete();

        return back()->with('success', __('Student removed.'));
    }

    private function uniqueRollNumber(Tenant $tenant, ?string $requested): string
    {
        $rollNumber = Str::upper(trim((string) $requested));
        $isValid = preg_match('/^R-[A-Z0-9]{8}$/', $rollNumber) === 1;
        $isTaken = $isValid && Student::withTrashed()
            ->where('tenant_id', $tenant->id)
            ->where('roll_number', $rollNumber)
            ->exists();

        while (! $isValid || $isTaken) {
            $rollNumber = 'R-'.Str::upper(Str::random(8));
            $isTaken = Student::withTrashed()
                ->where('tenant_id', $tenant->id)
                ->where('roll_number', $rollNumber)
                ->exists();
            $isValid = true;
        }

        return $rollNumber;
    }

    public function restore(int $student): RedirectResponse
    {
        $model = Student::withTrashed()->findOrFail($student);
        Gate::authorize('restore', $model);
        abort_unless($model->trashed(), 404);
        $model->restore();

        StudentActivityLog::create([
            'student_id' => $model->id,
            'user_id' => request()->user()->id,
            'action' => 'student_restored',
            'description' => 'Student archive was restored',
        ]);

        return back()->with('success', __('Student restored.'));
    }
}
