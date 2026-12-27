<?php

namespace App\Http\Requests\Admin;

use App\Models\Tenant;
use App\Services\HomepageSettings;
use App\Support\WhatsApp;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The details of a madrasa, as its own owner or admin changes them. */
class MadrasaProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Tenant::class) === true;
    }

    protected function prepareForValidation(): void
    {
        // Prayer times follow the clock of the madrasa: there is one time zone to choose.
        if (is_array($this->input('prayer'))) {
            $this->merge(['prayer' => [...$this->input('prayer'), 'timezone' => $this->input('timezone')]]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(HomepageSettings $website): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:180'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'whatsapp' => ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                if (WhatsApp::number(is_string($value) ? $value : null) === null) {
                    $fail(__('Write a mobile number. A number outside Pakistan starts with + and the country code.'));
                }
            }],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'timezone' => ['required', 'timezone'],
            'default_locale' => ['sometimes', 'required', 'string', Rule::in(['en', 'ur', 'ar'])],
            'prayer' => ['sometimes', 'array'],
            ...($this->has('prayer') ? $website->prayerRules() : []),
        ];
    }
}
