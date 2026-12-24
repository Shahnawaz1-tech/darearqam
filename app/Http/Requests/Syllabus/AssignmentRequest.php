<?php

namespace App\Http\Requests\Syllabus;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\Syllabus;
use App\Models\SyllabusAssignment;
use Illuminate\Support\Facades\Gate;

/** Who follows a syllabus. Whether class, section and subject fit is checked by SyllabusBuilder. */
class AssignmentRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        $syllabus = $this->route('syllabus');
        $assignment = $this->route('assignment');

        return $assignment instanceof SyllabusAssignment
            ? Gate::allows('view', $assignment->class)
            // Using a shared syllabus is allowed where changing it is not.
            : $syllabus instanceof Syllabus && Gate::allows('view', $syllabus);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $dates = ['starts_on' => ['nullable', 'date'], 'target_on' => ['nullable', 'date', 'after:starts_on']];

        return $this->route('assignment') instanceof SyllabusAssignment ? $dates : [
            ...$dates,
            'class_id' => ['required', 'integer', $this->ours('classes')],
            'section_id' => ['nullable', 'integer', $this->ours('student_sections')],
            'subject_id' => ['required', 'integer', $this->ours('subjects')],
            'by_section' => ['boolean'],
        ];
    }
}
