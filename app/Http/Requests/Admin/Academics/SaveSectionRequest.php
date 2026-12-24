<?php

namespace App\Http\Requests\Admin\Academics;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveSectionRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        $section = $this->record();

        return $section === null
            ? $this->user()?->can('create', MadrasaClass::class) ?? false
            : $section->class !== null && ($this->user()?->can('update', $section->class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        // A section is where its class is, unless the form says otherwise.
        if (! $this->has('branch_id')) {
            $this->merge(['branch_id' => MadrasaClass::query()->whereKey($this->integer('class_id'))->value('branch_id')]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $section = $this->record();
        $unique = fn (string $column) => Rule::unique('student_sections', $column)
            ->where('tenant_id', $this->tenantId())->where('class_id', $this->input('class_id'))->ignore($section?->id);

        return [
            'name' => ['required', 'string', 'max:60', $unique('name')],
            'code' => ['nullable', 'string', 'max:30', $unique('code')],
            'class_id' => ['required', 'integer', $this->ours('classes')
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $section?->class_id))],
            'branch_id' => ['nullable', 'integer', $this->ours('branches')],
            'teacher_id' => ['nullable', 'integer'],
            'assistant_teacher_id' => ['nullable', 'integer', 'different:teacher_id'],
            'room_number' => ['nullable', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['assistant_teacher_id.different' => __('The assistant must be another person than the section teacher.')];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $section = $this->record();
            $errors = $validator->errors();
            if ($errors->hasAny(['class_id', 'branch_id'])) {
                return;
            }
            $class = MadrasaClass::query()->find($this->integer('class_id'));
            if ($class === null) {
                return;
            }

            if ($class->branch_id !== null && $this->idOrNull('branch_id') !== $class->branch_id) {
                $errors->add('branch_id', __('The section branch must match the class branch.'));
            }
            if ($section !== null) {
                if ($class->id !== $section->class_id && ($section->students()->exists() || $section->enrollments()->exists() || $section->attendances()->exists())) {
                    $errors->add('class_id', __('A section cannot be moved to another class after student, enrollment, or attendance records are assigned.'));
                }
                $students = $section->students()->where('status', 'active')->count();
                $this->checkCapacity($validator, $students);
                if ($section->is_active && ! $this->boolean('is_active') && $students > 0) {
                    $errors->add('is_active', __(':count students are in this section. Move them, or archive the section and confirm it.', ['count' => $students]));
                }
            }

            $branchId = $this->idOrNull('branch_id') ?? $class->branch_id;
            $same = $section !== null && $section->branch_id === $branchId;
            $this->checkTeacher($validator, 'teacher_id', $this->idOrNull('teacher_id'), $branchId, $same ? $section->teacher_id : null);
            $this->checkTeacher($validator, 'assistant_teacher_id', $this->idOrNull('assistant_teacher_id'), $branchId, $same ? $section->assistant_teacher_id : null);
        }];
    }

    private function record(): ?StudentSection
    {
        $section = $this->route('section');

        return $section instanceof StudentSection ? $section : null;
    }
}
