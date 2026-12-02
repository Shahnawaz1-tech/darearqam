<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Students\GenerateAdmissionNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStudentRequest;
use App\Http\Requests\Admin\UpdateStudentRequest;
use App\Models\MadrasaClass;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentEnrollment;
use App\Models\StudentStatusHistory;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Branch;
use App\Models\StudentSection;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

class StudentController extends Controller
{
    public function account(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);
        $data = $request->validate([
            'account' => ['required', Rule::in(['student', 'parent'])],
            'action' => ['required', Rule::in(['enable', 'disable', 'reset'])],
        ]);

        $user = $data['account'] === 'student'
            ? $student->user
            : $student->guardians()->whereNotNull('user_id')->with('user')->get()->pluck('user')->filter()->first();
        abort_unless($user instanceof User, 404, 'No linked login account was found.');

        if ($data['action'] === 'reset') {
            $plainPassword = Str::password(18);
            $user->forceFill(['password' => $plainPassword, 'must_change_password' => true])->save();
            Inertia::flash('admissionCredentials', [
                'student' => $student->name,
                'accounts' => [['role' => ucfirst($data['account']), 'username' => $user->email, 'password' => $plainPassword]],
            ]);
        } else {
            $user->forceFill(['is_active' => $data['action'] === 'enable'])->save();
        }

        StudentActivityLog::create([
            'student_id' => $student->id,
            'user_id' => $request->user()->id,
            'action' => 'student_account_'.$data['action'],
            'description' => ucfirst($data['account']).' login '.$data['action'].'d',
        ]);

        return back()->with('success', 'Login account updated.');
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
            'status' => ['nullable', Rule::in(['active', 'pending_admission', 'inactive', 'suspended', 'transferred', 'graduated', 'withdrawn'])],
            'hifz' => ['nullable', Rule::in(['0', '1'])],
            'sort' => ['nullable', Rule::in(['name', 'admission_number', 'admission_date', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'trashed' => ['nullable', Rule::in(['0', '1'])],
        ]);

        $studentQuery = app(StudentAccess::class)->scope(
            Student::query(),
            $request->user(),
            ($filters['trashed'] ?? '0') === '1',
        );
        $studentQuery
            ->with(['class:id,name', 'section:id,name', 'user:id,email,is_active', 'guardians.user:id,name,email,is_active']);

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

        $sort = $filters['sort'] ?? 'name';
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
        $students = $studentQuery
            ->paginate(25)
            ->withQueryString()
            ->through(fn ($s) => [
                'id'          => $s->id,
                'name'        => $s->name,
                'admission_number' => $s->admission_number,
                'father_name' => $s->father_name,
                'roll_number' => $s->roll_number,
                'status'      => $s->status,
                'gender'      => $s->gender,
                'academic_year' => $s->academic_year,
                'class'       => $s->class ? ['id' => $s->class->id, 'name' => $s->class->name] : null,
                'admitted_at' => $s->admission_date?->toDateString(),
                'deleted_at' => $s->deleted_at?->toIso8601String(),
                'section' => $s->section?->name,
                'student_login' => $s->user ? ['email' => $s->user->email, 'active' => $s->user->is_active] : null,
                'parent_login' => $s->guardians->firstWhere('is_primary', true)?->user
                    ? ['email' => $s->guardians->firstWhere('is_primary', true)->user->email, 'active' => $s->guardians->firstWhere('is_primary', true)->user->is_active]
                    : null,
            ]);

        $classes = MadrasaClass::query()
            ->select(['id', 'name', 'is_active'])
            ->withCount(['students' => fn ($query) => app(StudentAccess::class)->scope($query, $request->user())])
            ->withCount([
                'students as active_students_count' => fn ($query) => app(StudentAccess::class)->scope($query, $request->user())->where('status', 'active'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (MadrasaClass $class) => [
                'id' => $class->id,
                'name' => $class->name,
                'is_active' => $class->is_active,
                'students_count' => $class->students_count,
                'active_students_count' => $class->active_students_count,
            ])
            ->values();

        $authorizedBranchId = $request->user()->isBranchAdmin()
            ? app(StudentAccess::class)->authorizedBranchId($request->user())
            : null;
        $branches = Branch::query()
            ->when($authorizedBranchId !== null, fn ($query) => $query->whereKey($authorizedBranchId))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Branch $branch) => ['id' => $branch->id, 'name' => $branch->name])->values();
        $sections = StudentSection::query()
            ->when($authorizedBranchId !== null, fn ($query) => $query->where(fn ($nested) => $nested->whereNull('branch_id')->orWhere('branch_id', $authorizedBranchId)))
            ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'class_id', 'branch_id'])
            ->map(fn (StudentSection $section) => ['id' => $section->id, 'name' => $section->name, 'class_id' => $section->class_id, 'branch_id' => $section->branch_id])->values();
        $teacherClassAssignments = DB::table('teacher_class')->where('tenant_id', $tenant->id)->get(['user_id', 'class_id'])->groupBy('user_id');
        $teachers = $tenant->users()
            ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($authorizedBranchId !== null, fn ($query) => $query->where('users.branch_id', $authorizedBranchId))
            ->orderBy('users.name')->get(['users.id', 'users.name'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'class_ids' => ($teacherClassAssignments->get($user->id) ?? collect())->pluck('class_id')->map(fn ($id) => (int) $id)->values(),
            ])->values();

        return Inertia::render('admin/students', [
            'students' => $students,
            'classes' => $classes,
            'academicSessions' => AcademicSession::active()->orderByDesc('is_current')->orderByDesc('starts_at')->get(['id', 'name', 'code', 'is_current']),
            'branches' => $branches,
            'sections' => $sections,
            'teachers' => $teachers,
            'canManageStudents' => Gate::allows('create', Student::class),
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

    public function store(StoreStudentRequest $request, TenantContext $tenantContext, GenerateAdmissionNumber $generator): RedirectResponse
    {
        Gate::authorize('create', Student::class);
        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);
        $validated = $request->validated();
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

        $photoPath = $photo?->store("tenants/{$tenant->id}/students/photos", 'private');

        $credentials = [];
        try {
            DB::transaction(function () use ($tenant, $validated, $photoPath, $request, $generator, &$credentials): void {
                $createStudentAccount = (bool) ($validated['create_student_account'] ?? false);
                $createParentAccount = (bool) ($validated['create_parent_account'] ?? false);
                $guardianEmail = Str::lower((string) ($validated['existing_parent_email'] ?? $validated['guardian_email'] ?? ''));
                if ($createParentAccount && $guardianEmail === '') {
                    abort(422, 'An email address is required to create a parent login.');
                }

                $studentData = collect($validated)->except([
                    'guardian_whatsapp', 'guardian_cnic', 'guardian_occupation',
                    'create_student_account', 'create_parent_account', 'existing_parent_email',
                ])->all();
                $student = Student::create([
                    ...$studentData,
                    'tenant_id' => $tenant->id,
                    'branch_id' => $request->user()->isBranchAdmin()
                        ? app(StudentAccess::class)->authorizedBranchId($request->user())
                        : ($validated['branch_id'] ?? null),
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
                    StudentEnrollment::create([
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
                }

                $parentUser = null;
                if ($guardianEmail !== '') {
                    $parentUser = User::query()->where('email', $guardianEmail)->first();
                    if ($parentUser !== null && ! $parentUser->is_parent_account) {
                        abort(422, 'That email address is already used by a non-parent account.');
                    }
                    if ($parentUser !== null) {
                        $membership = $parentUser->tenants()->whereKey($tenant->id)->first();
                        if ($membership !== null && $membership->pivot->role !== Tenant::ROLE_PARENT) {
                            abort(422, 'That email is linked to a non-parent role in this madrasa.');
                        }
                        if ($membership === null) {
                            $tenant->users()->attach($parentUser->id, ['role' => Tenant::ROLE_PARENT]);
                        }
                    }
                    if ($parentUser === null && $createParentAccount) {
                        $plainPassword = Str::password(18);
                        $parentUser = User::create([
                            'name' => $validated['guardian_name'] ?? $validated['father_name'] ?? 'Parent',
                            'email' => $guardianEmail,
                            'phone' => $validated['guardian_phone'] ?? null,
                            'password' => $plainPassword,
                        ]);
                        $parentUser->forceFill([
                            'email_verified_at' => now(),
                            'is_parent_account' => true,
                            'is_active' => true,
                            'must_change_password' => true,
                        ])->save();
                        $tenant->users()->attach($parentUser->id, ['role' => Tenant::ROLE_PARENT]);
                        $credentials[] = ['role' => 'Parent', 'username' => $guardianEmail, 'password' => $plainPassword];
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
                    ]);
                }

                if ($createStudentAccount) {
                    abort_if($student->user_id !== null, 422, 'This student already has a login account.');
                    $plainPassword = Str::password(18);
                    $username = Str::lower($student->admission_number).'@students.darearqam.local';
                    $studentUser = User::create([
                        'name' => $student->name,
                        'email' => $username,
                        'password' => $plainPassword,
                    ]);
                    $studentUser->forceFill([
                        'email_verified_at' => now(),
                        'is_active' => true,
                        'must_change_password' => true,
                    ])->save();
                    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
                    $student->update(['user_id' => $studentUser->id]);
                    $credentials[] = ['role' => 'Student', 'username' => $username, 'password' => $plainPassword];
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

        if ($credentials !== []) {
            Inertia::flash('admissionCredentials', ['student' => $validated['name'], 'accounts' => $credentials]);
        }

        return back()->with('success', 'Student admitted successfully.');
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);
        $validated = $request->validated();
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
        $oldAcademicYear = $student->academic_year;
        $oldAcademicSessionId = $student->academic_session_id;
        $photo = $request->file('photo');

        $photoPath = $photo?->store("tenants/{$student->tenant_id}/students/photos", 'private');

        try {
            DB::transaction(function () use ($student, $validated, $photoPath, $oldPhoto, $oldStatus, $oldClassId, $oldAcademicYear, $oldAcademicSessionId, $request): void {
                $student->update([
                    ...$validated,
                    'photo' => $photoPath ?? $oldPhoto,
                    'updated_by' => $request->user()->id,
                ]);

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

                    $exists = StudentEnrollment::where('student_id', $student->id)
                        ->where('academic_year', $student->academic_year)
                        ->where('class_id', $student->class_id)
                        ->exists();

                    abort_if($exists, 422, 'This student already has an enrollment for the target class and academic year.');

                    StudentEnrollment::create([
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

        return back()->with('success', 'Student updated.');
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
        return back()->with('success', 'Student removed.');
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

        return back()->with('success', 'Student restored.');
    }
}
