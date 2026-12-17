<?php

namespace App\Http\Requests\Admin;

use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Subject::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return [
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('subjects', 'code')
                    ->where('tenant_id', $tenantId)
                    ->where('class_id', $this->input('class_id')),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', 'max:80'],
            'weekly_periods' => ['nullable', 'integer', 'min:1', 'max:60'],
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
            'unit_type' => ['sometimes', Rule::in(['para', 'page', 'chapter', 'lesson', 'hadith', 'custom'])],
            'total_units' => ['nullable', 'integer', 'min:1', 'max:1000000'],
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
                if (! $validator->errors()->hasAny(['class_id', 'teacher_id']) && $this->filled('teacher_id')) {
                    $classBranchId = MadrasaClass::query()
                        ->whereKey($this->integer('class_id'))
                        ->value('branch_id');
                    $teacherBranchId = User::query()
                        ->whereKey($this->integer('teacher_id'))
                        ->value('branch_id');
                    if ($classBranchId !== null && $teacherBranchId !== null && (int) $classBranchId !== (int) $teacherBranchId) {
                        $validator->errors()->add('teacher_id', 'The selected teacher belongs to another branch.');
                    }
                }
            },
        ];
    }
}
