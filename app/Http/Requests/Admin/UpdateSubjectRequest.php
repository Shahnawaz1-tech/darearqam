<?php

namespace App\Http\Requests\Admin;

use App\Models\Subject;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $subject = $this->route('subject');

        return $subject instanceof Subject && ($this->user()?->can('update', $subject) ?? false);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return [
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:1000'],
            'teacher_id' => [
                'nullable',
                'integer',
                Rule::exists('tenant_user', 'user_id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->whereIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]),
                ),
            ],
            'is_active' => ['required', 'boolean'],
            'total_marks' => ['required', 'integer', 'min:1', 'max:9999'],
            'passing_marks' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    ! $validator->errors()->hasAny(['total_marks', 'passing_marks'])
                    && $this->integer('passing_marks') > $this->integer('total_marks')
                ) {
                    $validator->errors()->add('passing_marks', 'Passing marks cannot exceed total marks.');
                }
            },
        ];
    }
}
