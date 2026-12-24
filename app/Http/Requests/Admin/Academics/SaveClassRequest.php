<?php

namespace App\Http\Requests\Admin\Academics;

use App\Models\AdmissionApplication;
use App\Models\MadrasaClass;
use App\Models\Subject;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveClassRequest extends AcademicRequest
{
    public const TYPES = ['hifz', 'nazra', 'dars_e_nizami', 'tajweed', 'arabic', 'modern', 'general'];

    public function authorize(): bool
    {
        $class = $this->record();

        return $class === null
            ? $this->user()?->can('create', MadrasaClass::class) ?? false
            : $this->user()?->can('update', $class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $class = $this->record();
        // A form that does not ask for the branch must not take it away.
        if ($class !== null && ! $this->has('branch_id')) {
            $this->merge(['branch_id' => $class->branch_id]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $class = $this->record();
        $sessionId = $this->input('academic_session_id');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('classes', 'name')
                ->where('tenant_id', $this->tenantId())
                ->where('academic_session_id', $sessionId)
                ->where('branch_id', $this->idOrNull('branch_id'))
                ->ignore($class?->id)],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('classes', 'code')
                ->where('tenant_id', $this->tenantId())
                ->where('academic_session_id', $sessionId)
                ->ignore($class?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'type' => ['required', Rule::in(self::TYPES)],
            'department_id' => ['required', 'integer', $this->ours('admission_departments')
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $class?->department_id))],
            'branch_id' => ['nullable', 'integer', $this->ours('branches')],
            'academic_session_id' => ['required', 'integer', $this->ours('academic_sessions')
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $class?->academic_session_id))],
            'class_teacher_id' => ['nullable', 'integer'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['boolean'],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', $this->ours('subjects')],
            'teacher_ids' => ['array'],
            'teacher_ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $class = $this->record();
            $errors = $validator->errors();
            $branchId = $this->idOrNull('branch_id');

            if ($class !== null) {
                $students = $class->students()->where('status', 'active')->count();
                $this->checkCapacity($validator, $students);
                if (! $errors->has('academic_session_id') && $this->integer('academic_session_id') !== $class->academicSession?->id && $this->hasHistory($class)) {
                    $errors->add('academic_session_id', __('A class session cannot be changed after students, enrollment, attendance, exam, or application records are assigned.'));
                }
                if ($class->is_active && $this->has('is_active') && ! $this->boolean('is_active') && $students > 0) {
                    $errors->add('is_active', __(':count students are in this class. Move them before you switch it off.', ['count' => $students]));
                }
            }
            if ($errors->has('branch_id')) {
                return;
            }

            $this->checkTeacher($validator, 'class_teacher_id', $this->idOrNull('class_teacher_id'), $branchId, $branchId === $class?->branch_id ? $class?->class_teacher_id : null);
            foreach (array_map(intval(...), (array) $this->input('teacher_ids', [])) as $teacherId) {
                $this->checkTeacher($validator, 'teacher_ids', $teacherId, $branchId);
            }
            $this->checkSubjects($validator, $branchId, $class);
        }];
    }

    /** A subject belongs to its first class, so it goes to another branch's class only by mistake. */
    private function checkSubjects(Validator $validator, ?int $branchId, ?MadrasaClass $class): void
    {
        $subjectIds = array_map(intval(...), (array) $this->input('subject_ids', []));
        if ($subjectIds === [] || $validator->errors()->hasAny(['subject_ids', 'subject_ids.*'])) {
            return;
        }
        $foreign = Subject::query()->whereKey($subjectIds)
            ->when($class !== null, fn ($query) => $query->where('class_id', '!=', $class?->id))
            ->whereHas('class', fn ($home) => $home->whereNotNull('branch_id')->where('branch_id', '!=', $branchId ?? 0))
            ->pluck('name');
        if ($foreign->isNotEmpty()) {
            $validator->errors()->add('subject_ids', __('These subjects belong to another branch: :names', ['names' => $foreign->implode(', ')]));
        }
    }

    private function hasHistory(MadrasaClass $class): bool
    {
        return $class->students()->exists()
            || $class->enrollments()->exists()
            || $class->exams()->exists()
            || $class->attendances()->exists()
            || AdmissionApplication::query()->where('class_id', $class->id)->exists();
    }

    private function record(): ?MadrasaClass
    {
        $class = $this->route('class');

        return $class instanceof MadrasaClass ? $class : null;
    }
}
