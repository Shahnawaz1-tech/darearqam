<?php

namespace App\Http\Requests\Syllabus;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\Syllabus;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Services\Syllabus\SyllabusCatalog;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A unit, topic or subtopic. Of a published version only the targets can change. */
class SyllabusItemRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        return Gate::allows('update', $this->syllabus());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $targets = [
            'description' => ['nullable', 'string', 'max:2000'],
            'objectives' => ['nullable', 'string', 'max:2000'],
            'planned_from' => ['nullable', 'date'],
            'planned_to' => ['nullable', 'date', 'after_or_equal:planned_from'],
            'periods' => ['nullable', 'integer', 'between:1,500'],
        ];
        $item = $this->route('item');
        if ($item instanceof SyllabusItem && ! $item->version->isDraft()) {
            return $targets;
        }

        return [
            ...$targets,
            'title' => ['required', 'string', 'max:200'],
            'parent_id' => ['present', 'nullable', 'integer'],
            'measure' => ['required', Rule::in(SyllabusCatalog::MEASURES)],
            'unit_label' => ['nullable', 'required_if:measure,custom', 'string', 'max:40'],
            'quantity' => ['required', 'integer', 'between:1,100000'],
            'first_unit' => ['nullable', 'integer', 'between:1,100000'],
            'prerequisite_id' => ['nullable', 'integer'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $session = $this->syllabus()->session;
            foreach (['planned_from', 'planned_to'] as $field) {
                $day = $validator->errors()->has($field) ? null : $this->date($field)?->toDateString();
                if ($session !== null && $day !== null && (($session->starts_at !== null && $day < $session->starts_at->toDateString())
                    || ($session->ends_at !== null && $day > $session->ends_at->toDateString()))) {
                    $validator->errors()->add($field, __('This day is outside the session :name.', ['name' => $session->name]));
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        $data = $this->validated();

        return array_key_exists('title', $data) ? [...$data, 'first_unit' => $data['first_unit'] ?? 1] : $data;
    }

    private function syllabus(): Syllabus
    {
        $item = $this->route('item');
        $version = $this->route('version');

        return match (true) {
            $item instanceof SyllabusItem => $item->version->syllabus,
            $version instanceof SyllabusVersion => $version->syllabus,
            default => abort(404),
        };
    }
}
