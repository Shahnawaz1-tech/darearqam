<?php

namespace App\Support\Admissions;

use Closure;

/** How numbers are written on paper and typed by families, and how they are kept. */
final class ApplicationRules
{
    /** Any way of writing a Pakistani mobile number: 0300 1234567, +92 300-1234567, 0092… */
    public static function mobile(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (preg_match('/^03\d{9}$/', (string) self::normalMobile((string) $value)) !== 1) {
                $fail(__('Write a mobile number like 0300 1234567.'));
            }
        };
    }

    /** An identity card or B-form number: 13 digits, with or without dashes. */
    public static function cnic(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (self::normalCnic((string) $value) === null) {
                $fail(__('Write all 13 digits, like 12345-1234567-1.'));
            }
        };
    }

    /** Any telephone number, also one abroad. */
    public static function phone(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $number = self::englishDigits((string) $value);
            $digits = strlen((string) preg_replace('/\D+/', '', $number));
            if (preg_match('/^\+?[0-9 ()\-]+$/', $number) !== 1 || $digits < 7 || $digits > 15) {
                $fail(__('Write a complete telephone number.'));
            }
        };
    }

    /** As the student record keeps it: 12345-1234567-1. Null when it is not 13 digits. */
    public static function normalCnic(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', self::englishDigits((string) $number)) ?? '';

        return strlen($digits) === 13 ? substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12) : null;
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
    public static function englishDigits(string $text): string
    {
        $western = array_map(strval(...), range(0, 9));

        return str_replace([...mb_str_split('۰۱۲۳۴۵۶۷۸۹'), ...mb_str_split('٠١٢٣٤٥٦٧٨٩')], [...$western, ...$western], $text);
    }
}
