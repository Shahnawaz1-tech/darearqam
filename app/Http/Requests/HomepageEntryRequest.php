<?php

namespace App\Http\Requests;

use App\Services\HomepageContent;
use App\Services\HomepageSettings;
use App\Support\Homepage\EntryTypes;
use App\Support\Homepage\PublicImage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Builds its rules from the content type's field definitions. */
class HomepageEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Role access is enforced by the route group.
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = (string) $this->route('type');
        $definition = EntryTypes::all()[$type] ?? abort(404);
        $creating = $this->route('id') === null;
        $rules = [];

        foreach ($definition['fields'] as $field) {
            $key = $field['key'];
            $required = (bool) ($field['required'] ?? false);
            $presence = $required ? 'required' : 'nullable';

            if ($field['kind'] === 'i18n' || $field['kind'] === 'i18n_long') {
                $max = $field['max'] ?? ($field['kind'] === 'i18n' ? 200 : 1000);
                $rules[$key] = [$presence, 'array:'.implode(',', HomepageContent::LOCALES)];
                foreach (HomepageContent::LOCALES as $locale) {
                    $others = array_map(fn (string $other): string => "{$key}.{$other}", array_values(array_diff(HomepageContent::LOCALES, [$locale])));
                    $rules["{$key}.{$locale}"] = [$required ? 'required_without_all:'.implode(',', $others) : 'nullable', 'nullable', 'string', 'max:'.$max];
                }

                continue;
            }

            $rules[$key] = match ($field['kind']) {
                'number' => [$presence, 'integer', 'min:0', 'max:1000000000'],
                'bool' => ['boolean'],
                'url' => [$presence, 'string', 'max:500', HomepageSettings::URL_RULE],
                'select' => [$presence, Rule::in($field['options'])],
                'datetime' => ['nullable', 'date'],
                'image' => PublicImage::rules($required && $creating),
                'file' => ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480'],
                default => [$presence, 'string', 'max:200'],
            };
        }

        return $rules;
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // A religious answer is never published without the scholar who approved it.
            if ($this->route('type') === 'question' && $this->boolean('is_published')) {
                if (blank($this->input('approved_by'))) {
                    $validator->errors()->add('approved_by', 'Enter the scholar who approved this answer before publishing.');
                }
                if (array_filter((array) $this->input('body')) === []) {
                    $validator->errors()->add('body.ur', __('Write the answer before publishing.'));
                }
            }
        }];
    }
}
