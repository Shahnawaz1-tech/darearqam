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
        $creating = $this->route('id') === null;
        $rules = [];

        foreach ($this->fields() as $field) {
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
                'number' => [$presence, 'integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 1000000000)],
                'bool' => ['boolean'],
                'url' => [$presence, 'string', 'max:500', HomepageSettings::URL_RULE],
                'select' => [$presence, Rule::in($field['options'])],
                'datetime' => ['nullable', 'date'],
                'image' => PublicImage::rules($required && $creating),
                'file' => ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480'],
                'long' => [$presence, 'string', 'max:1000'],
                default => [$presence, 'string', 'max:200'],
            };

            // A picture the entry cannot do without can be replaced, never taken away.
            if (in_array($field['kind'], ['image', 'file'], true) && ! $required) {
                $rules["remove_{$key}"] = ['boolean'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> The words of the form, so that a message names the box people see. */
    public function attributes(): array
    {
        $names = [];
        foreach ($this->fields() as $field) {
            $names[$field['key']] = $field['label'];
            foreach (HomepageContent::LOCALES as $locale) {
                $names["{$field['key']}.{$locale}"] = $field['label'];
            }
        }

        return $names;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required_without_all' => __('Write this in at least one language.'),
            'regex' => __('Choose a page of the website, or write an address that starts with https://.'),
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $type = (string) $this->route('type');

            if ($this->boolean('is_published')) {
                foreach (EntryTypes::missingToPublish($type, $this->all()) as $key => $message) {
                    $validator->errors()->add($key, $message);
                }
            }
            if ($type === 'stat' && $this->input('source') === 'manual' && blank($this->input('value'))) {
                $validator->errors()->add('value', __('Write the number, or choose where it is counted from.'));
            }
            if ($type === 'holder' && (int) $this->input('marks') > (int) $this->input('total')) {
                $validator->errors()->add('marks', __('The marks cannot be more than the total.'));
            }
        }];
    }

    /** @return list<array<string, mixed>> */
    private function fields(): array
    {
        return (EntryTypes::all()[(string) $this->route('type')] ?? abort(404))['fields'];
    }
}
