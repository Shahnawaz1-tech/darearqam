<?php

namespace App\Http\Requests\Admin;

use App\Models\SyllabusTarget;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveSyllabusTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageTargets', SyllabusTarget::class) ?? false;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();
        $routeTarget = $this->route('target');
        $ignoreId = $routeTarget instanceof SyllabusTarget ? $routeTarget->id : null;
        return [
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
            'term' => ['required', Rule::in(['quarterly', 'half_yearly', 'annual'])],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'subject_id' => [
                'required', 'integer', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId),
                Rule::unique('syllabus_targets', 'subject_id')
                    ->where('tenant_id', $tenantId)
                    ->where('academic_year_id', $this->input('academic_year_id'))
                    ->where('term', $this->input('term'))
                    ->where('class_id', $this->input('class_id'))
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'from_unit' => ['required', 'string', 'max:120'],
            'to_unit' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['class_id', 'subject_id', 'from_unit', 'to_unit'])) {
                return;
            }

            $subject = \App\Models\Subject::query()->find($this->integer('subject_id'));
            if ($subject === null || (int) $subject->class_id !== $this->integer('class_id')) {
                $validator->errors()->add('subject_id', __('syllabus.validation.subject_class'));

                return;
            }

            if ($subject->unit_type !== 'custom') {
                if (filter_var($this->input('from_unit'), FILTER_VALIDATE_INT) === false
                    || filter_var($this->input('to_unit'), FILTER_VALIDATE_INT) === false
                    || (int) $this->input('from_unit') < 1 || (int) $this->input('to_unit') < 1) {
                    $validator->errors()->add('from_unit', __('syllabus.validation.numeric_units'));

                    return;
                }

                if ((float) $this->input('to_unit') < (float) $this->input('from_unit')) {
                    $validator->errors()->add('to_unit', __('syllabus.validation.to_after_from'));
                }
                if ($subject->total_units !== null && (float) $this->input('to_unit') > (int) $subject->total_units) {
                    $validator->errors()->add('to_unit', __('syllabus.validation.within_total'));
                }
            } elseif (is_numeric($this->input('from_unit')) && is_numeric($this->input('to_unit'))
                && (float) $this->input('to_unit') < (float) $this->input('from_unit')) {
                $validator->errors()->add('to_unit', __('syllabus.validation.to_after_from'));
            }
        }];
    }
}
