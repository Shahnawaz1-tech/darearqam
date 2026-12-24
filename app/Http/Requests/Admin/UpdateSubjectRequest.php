<?php

namespace App\Http\Requests\Admin;

use App\Models\MadrasaClass;
use App\Models\Subject;
use Illuminate\Validation\Validator;

class UpdateSubjectRequest extends StoreSubjectRequest
{
    public function authorize(): bool
    {
        $subject = $this->record();

        return $subject !== null && ($this->user()?->can('update', $subject) ?? false);
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            $subject = $this->record();
            if ($subject === null) {
                return;
            }

            if ($subject->results()->exists()) {
                if ($subject->class_id !== $this->integer('class_id')) {
                    $validator->errors()->add('class_id', __('A subject cannot be moved after it is used by exams or results.'));
                }
                if ($subject->total_marks !== $this->integer('total_marks') || $subject->passing_marks !== $this->integer('passing_marks')) {
                    $validator->errors()->add('total_marks', __('Mark limits cannot be changed after exam results are recorded.'));
                }
            }
            if ($this->filled('total_units') && $subject->syllabusTargets()->exists()) {
                $maxTarget = $subject->syllabusTargets()->selectRaw('MAX(CAST(to_unit AS DECIMAL(12,2))) as max_unit')->value('max_unit');
                if ($maxTarget !== null && (float) $this->input('total_units') < (float) $maxTarget) {
                    $validator->errors()->add('total_units', __('Total units cannot be below an existing syllabus target.'));
                }
            }
            if ($this->filled('unit_type') && $subject->unit_type !== $this->input('unit_type') && $subject->syllabusTargets()->exists()) {
                $validator->errors()->add('unit_type', __('Unit type cannot be changed while syllabus targets use this book.'));
            }
        }];
    }

    protected function record(): ?Subject
    {
        $subject = $this->route('subject');

        return $subject instanceof Subject ? $subject : null;
    }

    protected function otherClasses(): array
    {
        $subject = $this->record();

        // The old first class goes when another one takes its place.
        return $subject === null ? [] : array_values(array_map(
            intval(...),
            $subject->classes()->whereKeyNot($subject->class_id)->pluck('classes.id')->all(),
        ));
    }

    protected function keptTeacher(?int $branchId): ?int
    {
        $subject = $this->record();
        $before = $subject === null ? null : MadrasaClass::query()->whereKey($subject->class_id)->value('branch_id');

        return $subject !== null && $before === $branchId ? $subject->teacher_id : null;
    }
}
