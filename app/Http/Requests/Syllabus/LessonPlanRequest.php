<?php

namespace App\Http\Requests\Syllabus;

use App\Http\Requests\Admin\Academics\AcademicRequest;

/** A lesson for a coming day. Class, topic and day are checked by LessonPlanner. */
class LessonPlanRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'assignment_id' => ['required', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'item_id' => ['required', 'integer'],
            'planned_on' => ['required', 'date_format:Y-m-d'],
            'teacher_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'between:1,100000'],
            'periods' => ['nullable', 'integer', 'between:1,20'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
