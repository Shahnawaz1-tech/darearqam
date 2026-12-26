<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** The person who will run a madrasa. */
class AdministratorRequest extends FormRequest
{
    /** They choose their own password with a link that works once … */
    public const LOGIN_LINK = 'link';

    /** … or get a first password, which they must change when they sign in. */
    public const LOGIN_PASSWORD = 'password';

    /** The platform routes check this too. */
    public function authorize(): bool
    {
        return (bool) $this->user()?->isPlatformAdmin();
    }

    /** @return array<string, list<mixed>> */
    public static function fields(): array
    {
        return [
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9()\-\s]{7,32}$/'],
            'admin_login' => ['required', Rule::in([self::LOGIN_LINK, self::LOGIN_PASSWORD])],
            'admin_password' => ['exclude_unless:admin_login,'.self::LOGIN_PASSWORD, 'required', 'string', Password::default()],
        ];
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return self::fields();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['admin_phone.regex' => __('Write a phone number with digits only. It may start with + and have spaces or hyphens.')];
    }

    /**
     * @param  array<string, mixed>  $data  Checked with the rules above.
     * @return array{name: string, email: string, phone: string|null, password: string|null}
     */
    public static function person(array $data): array
    {
        return [
            'name' => (string) $data['admin_name'],
            'email' => (string) $data['admin_email'],
            'phone' => isset($data['admin_phone']) ? (string) $data['admin_phone'] : null,
            'password' => isset($data['admin_password']) ? (string) $data['admin_password'] : null,
        ];
    }
}
