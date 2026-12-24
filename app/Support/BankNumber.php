<?php

namespace App\Support;

/** Account numbers as people type them, checked before money is sent to them. */
final class BankNumber
{
    /** Urdu and Arabic keyboards type their own digits; banks want 0-9. */
    public static function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $digits = [];
        foreach (range(0, 9) as $digit) {
            $digits[mb_chr(0x0660 + $digit)] = (string) $digit;
            $digits[mb_chr(0x06F0 + $digit)] = (string) $digit;
        }
        $value = trim(strtr($value, $digits));

        return $value === '' ? null : $value;
    }

    public static function iban(mixed $value): ?string
    {
        $value = self::clean($value);

        return $value === null ? null : strtoupper((string) preg_replace('/[\s\-]+/u', '', $value));
    }

    /** The check digits (ISO 13616), which catch a mistyped or swapped character. */
    public static function validIban(string $iban): bool
    {
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1 || (str_starts_with($iban, 'PK') && strlen($iban) !== 24)) {
            return false;
        }
        $remainder = 0;
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $character) {
            $number = ctype_digit($character) ? $character : (string) (ord($character) - 55);
            foreach (str_split($number) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }
        }

        return $remainder === 1;
    }
}
