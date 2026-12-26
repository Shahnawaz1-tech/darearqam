<?php

namespace App\Http\Requests\Platform;

use App\Models\Tenant;
use App\Services\MadrasaLogo;
use App\Services\MadrasaRegistration;
use App\Support\Countries;
use App\Support\MadrasaAddress;
use App\Support\WhatsApp;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** The details of a madrasa, as the platform owner changes them. */
class MadrasaRequest extends FormRequest
{
    private const PHONE = 'regex:/^\+?[0-9()\-\s]{7,40}$/';

    /** The platform routes check this too. */
    public function authorize(): bool
    {
        return $this->user()?->platformRole()?->mayOpen($this->route()->getName()) === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => MadrasaAddress::clean($this->input('slug')) ?: null,
            'registration_number' => is_string($this->input('registration_number'))
                ? (preg_replace('/\s+/u', ' ', trim($this->input('registration_number'))) ?: null)
                : null,
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $madrasa = $this->madrasa();
        $number = Rule::unique(Tenant::class, 'registration_number');

        return [
            'name' => ['required', 'string', 'max:120'],
            'registration_number' => ['nullable', 'string', 'max:60', $madrasa === null ? $number : $number->ignore($madrasa->id)],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40', self::PHONE],
            'whatsapp' => ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                if (WhatsApp::number(is_string($value) ? $value : null) === null) {
                    $fail(__('Write a mobile number. A number outside Pakistan starts with + and the country code.'));
                }
            }],
            'country' => ['nullable', 'string', Rule::in(Countries::CODES)],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            // A new madrasa without one gets an address made from its name.
            'slug' => [$madrasa === null ? 'nullable' : 'required', ...MadrasaAddress::rules($madrasa)],
            'logo' => ['nullable', ...MadrasaLogo::rules()],
            'remove_logo' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...MadrasaAddress::messages(),
            'registration_number.unique' => __('Another madrasa already has this registration number. It may be a deleted one.'),
            'contact_phone.regex' => __('Write a phone number with digits only. It may start with + and have spaces or hyphens.'),
            'admin_phone.regex' => __('Write a phone number with digits only. It may start with + and have spaces or hyphens.'),
        ];
    }

    /** @return array<string, string|null> */
    public function details(): array
    {
        $data = $this->validated();

        return Arr::mapWithKeys(MadrasaRegistration::DETAILS, fn (string $field): array => [$field => $data[$field] ?? null]);
    }

    protected function madrasa(): ?Tenant
    {
        $madrasa = $this->route('tenant');

        return $madrasa instanceof Tenant ? $madrasa : null;
    }
}
