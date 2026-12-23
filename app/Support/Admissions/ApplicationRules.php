<?php

namespace App\Support\Admissions;

use App\Models\AdmissionApplication;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** One set of rules for the family's form and for the office's corrections. */
final class ApplicationRules
{
    /** @return array<string, list<mixed>> */
    public static function fields(int $tenantId): array
    {
        return [
            'student_name' => ['required', 'string', 'max:100'],
            'father_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1930-01-01'],
            'gender' => ['required', 'in:male,female'],
            'department_id' => [
                self::exists('admission_departments', $tenantId) ? 'required' : 'nullable', 'integer',
                self::own('admission_departments', $tenantId),
            ],
            'father_mobile' => ['required', 'string', 'max:20', self::mobile()],
            'guardian_whatsapp' => ['nullable', 'string', 'max:20', self::mobile()],
            'guardian_name' => ['nullable', 'string', 'max:100'],
            'guardian_relationship' => ['nullable', 'string', 'max:50'],
            'current_address' => ['required', 'string', 'max:500'],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'previous_class' => ['nullable', 'string', 'max:100'],
            'hifz_status' => ['required', Rule::in(AdmissionApplication::HIFZ)],
            'current_para' => ['nullable', 'integer', 'between:1,30'],
        ];
    }

    /** @return list<string|ValidationRule> */
    public static function branch(int $tenantId, bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'integer', self::own('branches', $tenantId)];
    }

    /** Any way of writing a Pakistani mobile number: 0300 1234567, +92 300-1234567, 0092… */
    private static function mobile(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (preg_match('/^03\d{9}$/', (string) self::normalMobile((string) $value)) !== 1) {
                $fail(__('Write a mobile number like 0300 1234567.'));
            }
        };
    }

    /** 0300-1234567 and +92 300 1234567 are the same number. */
    public static function normalMobile(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', self::englishDigits((string) $number)) ?? '';

        return $digits === '' ? null : (string) preg_replace('/^(?:00)?92(?=3\d{9}$)/', '0', $digits);
    }

    /** Families copy the application number by hand: dash, spaces and small letters do not matter. */
    public static function plainNumber(string $number): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', self::englishDigits($number)));
    }

    /** An Urdu or Arabic keyboard writes ۰۳۰۰ or ٠٣٠٠ for 0300. */
    private static function englishDigits(string $text): string
    {
        $western = array_map(strval(...), range(0, 9));

        return str_replace([...mb_str_split('۰۱۲۳۴۵۶۷۸۹'), ...mb_str_split('٠١٢٣٤٥٦٧٨٩')], [...$western, ...$western], $text);
    }

    private static function own(string $table, int $tenantId): mixed
    {
        return Rule::exists($table, 'id')->where('tenant_id', $tenantId)->where('is_active', true);
    }

    private static function exists(string $table, int $tenantId): bool
    {
        return DB::table($table)->where('tenant_id', $tenantId)->where('is_active', true)->exists();
    }
}
