<?php

namespace App\Http\Requests\Admin;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        Gate::authorize('create', \App\Models\Student::class);

        return true;
    }

    public function rules(): array
    {
        return $this->studentRules();
    }

    public function studentRules(): array
    {
        $tenantId = app(\App\Tenancy\TenantContext::class)->current()?->id;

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
            'emergency_contact' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'string', 'regex:/^(?:\+92|0)3\d{2}[- ]?\d{7}$/', 'max:32'],
            'mother_name' => ['nullable', 'string', 'max:100'],
            'class_id' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'requested_class' => ['nullable', 'string', 'max:100'],
            'admission_approved' => ['nullable', 'boolean'],
            'section_id' => ['nullable', 'integer', Rule::exists('student_sections', 'id')->where(fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->where('class_id', $this->input('class_id'))
                ->where(fn ($nested) => $nested->whereNull('branch_id')->orWhere('branch_id', $this->input('branch_id'))))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'assigned_teacher_id' => [
                'nullable',
                'integer',
                Rule::exists('teacher_class', 'user_id')->where(fn ($query) => $query
                    ->where('tenant_id', $tenantId)
                    ->where('class_id', $this->input('class_id'))),
            ],
            'roll_number' => ['nullable', 'string', 'max:30'],
            'phone' => [Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')), 'nullable', 'string', 'regex:/^(?:\+92|0)3\d{2}[- ]?\d{7}$/', 'max:32'],
            'email' => [Rule::requiredIf(fn (): bool => $this->boolean('create_student_account')), 'nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($this->route('student')?->user_id)],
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
            'admission_date' => ['nullable', 'date'],
            'session' => ['nullable', 'string', 'max:20'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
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
            'parent_declaration_accepted' => [
                Rule::excludeIf(fn (): bool => ! $this->boolean('admission_mode')),
                Rule::requiredIf(fn (): bool => $this->boolean('admission_mode')),
                'accepted',
            ],
            'parent_signature_name' => ['nullable', 'string', 'max:100'],
            'declaration_date' => ['nullable', 'date'],
            'admission_approved_by' => ['nullable', 'string', 'max:100'],
            'madrasa_stamp_present' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(['active', 'pending_admission', 'inactive', 'suspended', 'transferred', 'graduated', 'withdrawn'])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
            'guardian_whatsapp' => ['nullable', 'string', 'regex:/^(?:\+92|0)3\d{2}[- ]?\d{7}$/', 'max:32'],
            'guardian_cnic' => ['nullable', 'string', 'regex:/^\d{5}-\d{7}-\d$/', 'max:32'],
            'guardian_occupation' => ['nullable', 'string', 'max:120'],
            'create_student_account' => ['nullable', 'boolean'],
            'create_parent_account' => ['nullable', 'boolean'],
            'existing_parent_email' => ['nullable', 'email', 'max:255'],
        ];
    }

}
