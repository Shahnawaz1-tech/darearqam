<?php

namespace App\Http\Requests\Syllabus;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\TeachingEntry;
use App\Services\Syllabus\SyllabusCatalog;
use Illuminate\Validation\Rule;

/**
 * What was taught, or a correction of it. Whether the person may record this
 * class, and whether the part fits the topic, is checked by TeachingLog.
 */
class TeachingEntryRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isCorrection = $this->route('entry') instanceof TeachingEntry;

        return [
            ...($isCorrection ? ['reason' => ['required', 'string', 'min:3', 'max:255']] : [
                'assignment_id' => ['required', 'integer'],
                'section_id' => ['nullable', 'integer'],
                'item_id' => ['required', 'integer'],
                'teacher_id' => ['nullable', 'integer'],
                'plan_id' => ['nullable', 'integer'],
                'request_key' => ['nullable', 'uuid'],
            ]),
            'taught_on' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::in(SyllabusCatalog::KINDS)],
            'from' => ['nullable', 'integer', 'min:1'],
            'to' => ['nullable', 'integer', 'min:1'],
            'part' => ['nullable', 'integer', 'between:1,100'],
            'periods' => ['nullable', 'integer', 'between:1,20'],
            'minutes' => ['nullable', 'integer', 'between:1,600'],
            'reference' => ['nullable', 'string', 'max:150'],
            'quality' => ['nullable', Rule::in(SyllabusCatalog::QUALITY)],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
