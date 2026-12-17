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
            'class_id' => [
                'required',
                'integer',
                Rule::exists('classes', 'id')->where('tenant_id', $tenantId)
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->route('subject')?->class_id)),
            ],
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('subjects', 'code')
                    ->where('tenant_id', $tenantId)
                    ->where('class_id', $this->input('class_id'))
                    ->ignore($this->route('subject')?->id),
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
                $subject = $this->route('subject');
                if ($subject instanceof Subject && $this->hasHistoricalResults($subject)) {
                    if ((int) $subject->class_id !== $this->integer('class_id')) {
                        $validator->errors()->add('class_id', 'A subject cannot be moved after it is used by exams or results.');
                    }
                    if ($subject->total_marks !== $this->integer('total_marks')
                        || $subject->passing_marks !== $this->integer('passing_marks')) {
                        $validator->errors()->add('total_marks', 'Mark limits cannot be changed after exam results are recorded.');
                    }
                }
                if ($subject instanceof Subject && $this->filled('total_units') && $subject->syllabusTargets()->exists()) {
                    $maxTarget = $subject->syllabusTargets()->selectRaw('MAX(CAST(to_unit AS DECIMAL(12,2))) as max_unit')->value('max_unit');
                    if ($maxTarget !== null && (float) $this->input('total_units') < (float) $maxTarget) {
                        $validator->errors()->add('total_units', 'Total units cannot be below an existing syllabus target.');
                    }
                }
                if ($subject instanceof Subject && $this->filled('unit_type')
                    && $subject->unit_type !== $this->input('unit_type')
                    && $subject->syllabusTargets()->exists()) {
                    $validator->errors()->add('unit_type', 'Unit type cannot be changed while syllabus targets use this book.');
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

    private function hasHistoricalResults(Subject $subject): bool
    {
        return $subject->results()->exists();
    }
}
