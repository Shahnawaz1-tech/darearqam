<?php

namespace App\Http\Requests\Admin;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        Gate::authorize('create', Student::class);

        return true;
    }

    /** The admission form asks for an email only to make a login, so no email simply means no login. */
    protected function prepareForValidation(): void
    {
        if ($this->boolean('admission_mode') && ! $this->filled('email')) {
            $this->merge(['create_student_account' => false]);
        }
    }

    public function rules(): array
    {
        return $this->studentRules();
    }

    public function studentRules(): array
    {
        $tenantId = app(TenantContext::class)->current()?->id;
        $classId = $this->integer('class_id');
        $branchId = $this->user()?->isBranchAdmin()
            ? app(StudentAccess::class)->authorizedBranchId($this->user())
            : ($this->filled('branch_id') ? $this->integer('branch_id') : null);
        $currentSession = $this->boolean('admission_mode')
            ? AcademicSession::query()->where('tenant_id', $tenantId)->active()->current()->first()
            : null;

        if ($currentSession !== null && ! $this->filled('academic_session_id')) {
            $this->merge(['academic_session_id' => $currentSession->id]);
        }

        return [
            'name' => ['required', 'string', 'max:100'],
            'first_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'father_name' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'string', 'max:100'],
            'mother_name' => ['nullable', 'string', 'max:100'],
            'guardian_name' => ['nullable', 'string', 'max:100'],
            'guardian_relationship' => ['nullable', 'string', 'max:50'],
            'guardian_phone' => ['nullable', 'string', 'regex:/^(?:\+92|0)3\d{2}[- ]?\d{7}$/', 'max:32'],
            'guardian_email' => [Rule::requiredIf(fn (): bool => $this->boolean('create_parent_account')), 'nullable', 'email', 'max:150'],
            'guardian_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact' => ['nullable', 'string', 'regex:/^(?:\+92|0)3\d{2}[- ]?\d{7}$/', 'max:32'],
            'mother_name' => ['nullable', 'string', 'max:100'],
            'class_id' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'requested_class' => ['nullable', 'string', 'max:100'],
            'admission_approved' => ['nullable', 'boolean'],
            'section_id' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode') && $classId > 0 && StudentSection::query()->where('tenant_id', $tenantId)->where('class_id', $classId)->where('is_active', true)->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId))->exists()), 'nullable', 'integer', Rule::exists('student_sections', 'id')->where(fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->where('class_id', $this->input('class_id'))
                ->where(fn ($nested) => $nested->whereNull('branch_id')->orWhere('branch_id', $branchId))
                ->when($this->boolean('admission_mode'), fn ($nested) => $nested->where('is_active', true)))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'assigned_teacher_id' => [
                'nullable',
                'integer',
                Rule::exists('teacher_class', 'user_id')->where(fn ($query) => $query
                    ->where('tenant_id', $tenantId)
                    ->where('class_id', $this->input('class_id'))),
            ],
            'roll_number' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'regex:/^(?:\+92|0)3\d{2}[- ]?\d{7}$/', 'max:32'],
            'email' => [Rule::requiredIf(fn (): bool => $this->boolean('create_student_account')), 'nullable', 'email', 'max:150', Rule::unique(User::class, 'email')->ignore($this->route('student')?->user_id)],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'date', 'before_or_equal:today'],
            'b_form' => ['nullable', 'string', 'regex:/^\d{5}-\d{7}-\d$/', 'max:20'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'religion' => ['nullable', 'string', 'max:80'],
            'address' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'max:80'],
            'admission_date' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'date'],
            'session' => ['nullable', 'string', 'max:20'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'academic_session_id' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
            'capacity_override' => ['nullable', 'boolean'],
            'department' => ['nullable', 'string', 'max:100'],
            'study_program' => ['nullable', 'string', 'max:100'],
            'enrollment_type' => ['nullable', 'string', 'max:30'],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'previous_class' => ['nullable', 'string', 'max:100'],
            'distinguishing_mark' => ['nullable', 'string', 'max:255'],
            'academic_qualification' => ['nullable', 'string', 'max:150'],
            'monthly_fee' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'has_two_photos' => ['nullable', 'boolean'],
            'has_b_form_copy' => ['nullable', 'boolean'],
            'has_father_cnic_copy' => ['nullable', 'boolean'],
            'has_previous_certificate' => ['nullable', 'boolean'],
            'parent_declaration_accepted' => ['nullable', 'boolean'],
            'parent_signature_name' => ['nullable', 'string', 'max:100'],
            'declaration_date' => ['nullable', 'date'],
            'admission_approved_by' => ['nullable', 'string', 'max:100'],
            'madrasa_stamp_present' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(['active', 'pending_admission', 'inactive', 'suspended', 'transferred', 'graduated', 'withdrawn'])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
            'guardian_whatsapp' => ['nullable', 'string', 'regex:/^(?:\+92|0)3\d{2}[- ]?\d{7}$/', 'max:32'],
            'can_receive_attendance_alerts' => ['nullable', 'boolean'],
            'guardian_cnic' => ['nullable', 'string', 'regex:/^\d{5}-\d{7}-\d$/', 'max:32'],
            'guardian_occupation' => ['nullable', 'string', 'max:120'],
            'create_student_account' => ['nullable', 'boolean'],
            'create_parent_account' => ['nullable', 'boolean'],
            'existing_parent_email' => ['nullable', 'email', 'max:255'],
            'subject_ids' => ['nullable', 'array'],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId)],
            'previous_session' => ['nullable', 'string', 'max:30'],
            'previous_registration_number' => ['nullable', 'string', 'max:40'],
            'date_of_leaving' => ['nullable', 'date'],
            'leaving_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $errors = $validator->errors();
                $tenantId = app(TenantContext::class)->current()?->id;
                $classId = $this->integer('class_id');
                $sectionId = $this->integer('section_id');
                $sessionId = $this->integer('academic_session_id');
                $branchId = $this->user()?->isBranchAdmin()
                    ? app(StudentAccess::class)->authorizedBranchId($this->user())
                    : ($this->filled('branch_id') ? $this->integer('branch_id') : null);

                if (! $errors->has('class_id') && $classId > 0) {
                    $class = MadrasaClass::query()
                        ->whereKey($classId)
                        ->where('tenant_id', $tenantId)
                        ->first(['id', 'branch_id', 'is_active', 'capacity', 'academic_session_id', 'session']);
                    $classBranchId = $class?->branch_id;

                    $mustMatch = $classBranchId !== null || ($this->user()?->isBranchAdmin() && $class !== null);
                    if ($mustMatch && (int) $classBranchId !== (int) $branchId) {
                        $errors->add('class_id', 'The selected class does not belong to the selected branch.');
                    }
                    if ($this->boolean('admission_mode') && $class !== null && ! $class->is_active) {
                        $errors->add('class_id', 'Only active classes can receive admissions.');
                    }
                }

                if (! $errors->hasAny(['class_id', 'section_id']) && $classId > 0 && $sectionId > 0) {
                    $section = StudentSection::query()
                        ->whereKey($sectionId)
                        ->where('tenant_id', $tenantId)
                        ->where('class_id', $classId)
                        ->first(['id', 'branch_id', 'is_active']);
                    if ($section === null) {
                        $validator->errors()->add('section_id', 'The selected section does not belong to the selected class.');
                    } elseif ($section->branch_id !== null && (int) $section->branch_id !== (int) $branchId) {
                        $validator->errors()->add('section_id', 'The selected section does not belong to the selected branch.');
                    } elseif ($this->boolean('admission_mode') && ! $section->is_active) {
                        $validator->errors()->add('section_id', 'Only active sections can receive admissions.');
                    }
                }

                if (! $errors->hasAny(['class_id', 'academic_session_id']) && $classId > 0 && $sessionId > 0) {
                    $academicSession = AcademicSession::query()
                        ->whereKey($sessionId)
                        ->where('tenant_id', $tenantId)
                        ->first(['id', 'name', 'code', 'is_active', 'is_current', 'admissions_open_at', 'admissions_close_at']);
                    $sessionName = $academicSession?->name;
                    $sessionCode = $academicSession?->code;
                    $sessionMatches = MadrasaClass::query()
                        ->whereKey($classId)
                        ->where('tenant_id', $tenantId)
                        ->where(function ($query) use ($sessionId, $sessionName, $sessionCode): void {
                            $query->where('academic_session_id', $sessionId)
                                ->orWhere('session', $sessionName)
                                ->orWhere('session', $sessionCode)
                                ->orWhereHas('academicSessions', fn ($relation) => $relation->whereKey($sessionId));
                        })
                        ->exists();
                    if (! $sessionMatches) {
                        $validator->errors()->add('academic_session_id', 'The selected class is not available for the selected academic session.');
                    }
                    if ($this->boolean('admission_mode')) {
                        $currentSession = AcademicSession::query()->where('tenant_id', $tenantId)->active()->current()->first();
                        if ($currentSession === null || $currentSession->id !== $sessionId) {
                            $errors->add('academic_session_id', 'Admissions are only available for the current academic session.');
                        } elseif (! $currentSession->admissionsAreOpen()) {
                            $errors->add('academic_session_id', 'The admission window for this academic session is closed.');
                        }
                    }
                }

                if ($this->boolean('capacity_override') && ! ($this->user()?->isMadrasaAdmin() ?? false)) {
                    $errors->add('capacity_override', __('Only a madrasa administrator can override class or section capacity.'));
                }

                if (! $errors->hasAny(['class_id', 'subject_ids', 'subject_ids.*'])) {
                    $subjectIds = collect($this->input('subject_ids', []))->map(fn ($id) => (int) $id)->filter()->unique();
                    if ($classId > 0 && $subjectIds->isNotEmpty()) {
                        $validCount = DB::table('class_subject')
                            ->where('tenant_id', $tenantId)
                            ->where('class_id', $classId)
                            ->whereIn('subject_id', $subjectIds)
                            ->distinct()
                            ->count('subject_id');
                        if ($validCount !== $subjectIds->count()) {
                            $errors->add('subject_ids', 'One or more selected subjects are not assigned to the selected class.');
                        }
                    }
                }

                if (! $errors->has('b_form')) {
                    $bForm = trim((string) $this->input('b_form'));
                    if ($bForm !== '') {
                        $duplicate = Student::withTrashed()
                            ->where('tenant_id', $tenantId)
                            ->where('b_form', $bForm)
                            ->when($this->route('student'), fn ($query, $student) => $query->whereKeyNot($student->id))
                            ->exists();
                        if ($duplicate) {
                            $errors->add('b_form', 'A student with this B-Form number already exists.');
                        }
                    }
                }

                if (! $errors->has('phone')) {
                    $phone = trim((string) $this->input('phone'));
                    if ($phone !== '') {
                        $duplicate = Student::withTrashed()
                            ->where('tenant_id', $tenantId)
                            ->where('phone', $phone)
                            ->when($this->route('student'), fn ($query, $student) => $query->whereKeyNot($student->id))
                            ->exists();
                        if ($duplicate) {
                            $errors->add('phone', 'A student with this mobile number already exists.');
                        }
                    }
                }
            },
        ];
    }
}
