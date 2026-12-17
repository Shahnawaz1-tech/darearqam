<?php

namespace App\Http\Requests;

use App\Models\SyllabusTarget;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveSyllabusCoverageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('target');
        if (! $target instanceof SyllabusTarget) {
            return false;
        }

        $teacher = $this->route('teacher');
        $teacherId = $teacher instanceof User ? (int) $teacher->id : (int) $this->user()?->id;

        return $this->user()?->can('submitCoverage', [$target, $teacherId]) ?? false;
    }

    public function rules(): array
    {
        $target = $this->route('target');
        $numeric = $target instanceof SyllabusTarget && $target->subject?->unit_type !== 'custom';
        $positionRules = ['nullable', 'string', 'max:120'];
        if ($numeric) {
            $positionRules = ['nullable', 'integer', 'min:1', 'max:1000000'];
        }

        return [
            'status' => ['required', Rule::in(['completed', 'partial', 'not_started'])],
            'completed_from' => $positionRules,
            'completed_to' => $positionRules,
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $target = $this->route('target');
            if (! $target instanceof SyllabusTarget || $validator->errors()->hasAny(['status', 'completed_from', 'completed_to'])) {
                return;
            }

            $status = $this->string('status')->value();
            $numeric = $target->subject?->unit_type !== 'custom';
            if ($status === 'partial' && (! $this->filled('completed_from') || ! $this->filled('completed_to'))) {
                $validator->errors()->add('completed_to', __('syllabus.validation.partial_positions'));

                return;
            }
            if ($status === 'completed' && (! $this->filled('completed_from') || ! $this->filled('completed_to'))) {
                $validator->errors()->add('completed_to', __('syllabus.validation.full_positions'));

                return;
            }
            if (! $numeric && (! is_numeric($this->input('completed_from')) || ! is_numeric($this->input('completed_to')))) {
                return;
            }

            $hasFrom = $this->filled('completed_from');
            $hasTo = $this->filled('completed_to');
            if ($hasFrom && $hasTo && (float) $this->input('completed_to') < (float) $this->input('completed_from')) {
                $validator->errors()->add('completed_to', __('syllabus.validation.to_after_from'));
            }
            if ($hasFrom && is_numeric($target->from_unit) && (float) $this->input('completed_from') < (float) $target->from_unit) {
                $validator->errors()->add('completed_from', __('syllabus.validation.before_target'));
            }
            if ($hasTo && is_numeric($target->to_unit) && (float) $this->input('completed_to') > (float) $target->to_unit) {
                $validator->errors()->add('completed_to', __('syllabus.validation.after_target'));
            }
            if ($status === 'completed' && $target->subject?->unit_type !== 'custom'
                && ((float) $this->input('completed_from') !== (float) $target->from_unit
                    || (float) $this->input('completed_to') !== (float) $target->to_unit)) {
                $validator->errors()->add('status', __('syllabus.validation.full_range'));
            }
            $total = $target->subject?->total_units;
            if ($hasTo && $total !== null && (float) $this->input('completed_to') > $total) {
                $validator->errors()->add('completed_to', __('syllabus.validation.within_total'));
            }
        }];
    }
}
