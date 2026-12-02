<?php

namespace App\Http\Requests\Admin;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\DB;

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
            'father_name' => ['nullable', 'string', 'max:100'],
            'mother_name' => ['nullable', 'string', 'max:100'],
            'guardian_name' => ['nullable', 'string', 'max:100'],
            'guardian_relationship' => ['nullable', 'string', 'max:50'],
            'guardian_phone' => ['nullable', 'string', 'max:32'],
            'guardian_email' => [Rule::requiredIf(fn (): bool => $this->boolean('create_parent_account')), 'nullable', 'email', 'max:150'],
            'guardian_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact' => ['nullable', 'string', 'max:32'],
            'mother_name' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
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
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:150'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'religion' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', 'string', 'max:80'],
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
            'status' => ['required', Rule::in(['active', 'pending_admission', 'inactive', 'suspended', 'transferred', 'graduated', 'withdrawn'])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
            'guardian_whatsapp' => ['nullable', 'string', 'max:32'],
            'guardian_cnic' => ['nullable', 'string', 'max:32'],
            'guardian_occupation' => ['nullable', 'string', 'max:120'],
            'create_student_account' => ['nullable', 'boolean'],
            'create_parent_account' => ['nullable', 'boolean'],
            'existing_parent_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('class_id') || ! $this->filled('academic_session_id')) {
                return;
            }

            $tenantId = app(\App\Tenancy\TenantContext::class)->current()?->id;
            $classSessionId = DB::table('classes')
                ->where('tenant_id', $tenantId)
                ->where('id', $this->input('class_id'))
                ->value('academic_session_id');
            $hasSessionAssignment = DB::table('class_academic_session')
                ->where('tenant_id', $tenantId)
                ->where('class_id', $this->input('class_id'))
                ->where('academic_session_id', $this->input('academic_session_id'))
                ->exists();

            if ((int) $classSessionId !== (int) $this->input('academic_session_id') && ! $hasSessionAssignment) {
                $validator->errors()->add('academic_session_id', 'The selected academic session is not assigned to this class.');
            }
        }];
    }
}
