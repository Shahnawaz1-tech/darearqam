<?php

namespace App\Http\Requests\Syllabus;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\SyllabusVersion;
use App\Services\Syllabus\SyllabusCatalog;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** "Para 1" to "Para 30" in one go. */
class ManyItemsRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        $version = $this->route('version');

        return $version instanceof SyllabusVersion && Gate::allows('update', $version->syllabus);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'first_number' => ['required', 'integer', 'between:1,10000'],
            'count' => ['required', 'integer', 'between:1,200'],
            'parent_id' => ['nullable', 'integer'],
            'measure' => ['required', Rule::in(SyllabusCatalog::MEASURES)],
            'unit_label' => ['nullable', 'required_if:measure,custom', 'string', 'max:40'],
            'quantity' => ['required', 'integer', 'between:1,10000'],
            'first_unit' => ['nullable', 'integer', 'between:1,100000'],
            'running' => ['boolean'],
            'periods' => ['nullable', 'integer', 'between:1,500'],
        ];
    }
}
