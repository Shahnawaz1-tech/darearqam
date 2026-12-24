<?php

namespace App\Support\Admissions;

use Illuminate\Support\Carbon;

/** The words of a printed application, in the chosen language. */
final class PrintWords
{
    public static function of(string $key, string $locale): ?string
    {
        $name = 'admissionPrint_'.str_replace('.', '_', $key);
        $word = trans($name, [], $locale);

        return is_string($word) && $word !== $name ? $word : null;
    }

    /** @param  array{type: string, value: mixed, choice?: string|null}  $answer  One answer of AdmissionForm::read(). */
    public static function answer(array $answer, string $locale): string
    {
        $value = $answer['value'];

        return match (true) {
            is_bool($value) => (string) self::of($value ? 'yes' : 'no', $locale),
            in_array($answer['choice'] ?? null, ['gender', 'hifz', 'sources'], true) => self::of("{$answer['choice']}_{$value}", $locale) ?? (string) $value,
            $answer['type'] === 'date' => self::date((string) $value, $locale),
            default => (string) $value,
        };
    }

    private static function date(string $value, string $locale): string
    {
        $day = Carbon::parse($value);
        $day->locale($locale);

        return $day->isoFormat('D MMMM YYYY');
    }
}
