<?php

namespace App\Support;

use App\Models\Student;

/** What Wifaq ul Madaris asks for, darja by darja. The list is in config/madrasa.php. */
class Wifaq
{
    public const OUTCOMES = ['passed', 'supplementary', 'failed', 'absent'];

    private const LEVEL_NAMES = [
        'hifz' => 'Hifz-ul-Quran',
        'tajweed_huffaz' => 'Tajweed for huffaz',
        'tajweed_ulama' => 'Tajweed for ulama',
        'mutawassitah' => 'Mutawassitah',
        'oola' => 'Darja Oola (registration)',
        'sanawiya_ammah' => 'Sanawiya Amma',
        'khassa_1' => 'Khassa, year 1',
        'khassa_2' => 'Khassa, year 2',
        'aliya_1' => 'Aliya, year 1',
        'aliya_2' => 'Aliya, year 2',
        'alamiya_1' => 'Alamiya, year 1',
        'alamiya_2' => 'Alamiya, year 2',
        'dirasat_1' => 'Dirasat Diniya, year 1',
        'dirasat_2' => 'Dirasat Diniya, year 2',
    ];

    public static function levelName(string $level): string
    {
        return (string) __(self::LEVEL_NAMES[$level] ?? $level);
    }

    public static function outcomeName(?string $outcome): string
    {
        return match ($outcome) {
            'passed' => (string) __('Pass'),
            'supplementary' => (string) __('Supplementary'),
            'failed' => (string) __('Fail'),
            'absent' => (string) __('Absent'),
            default => '',
        };
    }

    public static function missingName(string $field): string
    {
        return (string) __(match ($field) {
            'fatherName' => 'Father name',
            'gender' => 'Gender',
            'bForm' => 'B-form or CNIC',
            'dateOfBirth' => 'Date of birth',
            'registrationNumber' => 'Wifaq registration number',
            'photo' => 'Photo',
            default => $field,
        });
    }

    /** @return list<string> */
    public static function levels(): array
    {
        return array_map('strval', array_keys((array) config('madrasa.wifaq_levels')));
    }

    /** Whether a student may be admitted here without a registration number yet. */
    public static function registersHere(string $level, ?string $gender): bool
    {
        $who = config("madrasa.wifaq_levels.{$level}.register");

        return $who === 'all' || ($who !== null && $who === $gender);
    }

    /** Photos are asked of boys in some darjas, and never of girls. */
    public static function wantsPhoto(string $level, ?string $gender): bool
    {
        return $gender === 'male' && (bool) config("madrasa.wifaq_levels.{$level}.photo");
    }

    /**
     * What the office still has to fill in before admitting this student.
     *
     * @return list<string>
     */
    public static function missing(Student $student, string $level): array
    {
        $missing = [];
        if (blank($student->father_name)) {
            $missing[] = 'fatherName';
        }
        if (! in_array($student->gender, ['male', 'female'], true)) {
            $missing[] = 'gender';
        }

        if (blank($student->wifaq_registration_number)) {
            if (self::registersHere($level, $student->gender)) {
                if (blank($student->b_form)) {
                    $missing[] = 'bForm';
                }
                if ($student->date_of_birth === null) {
                    $missing[] = 'dateOfBirth';
                }
            } else {
                $missing[] = 'registrationNumber';
            }
        }

        if (self::wantsPhoto($level, $student->gender) && blank($student->photo)) {
            $missing[] = 'photo';
        }

        return $missing;
    }

    /** A B-form or CNIC number with its dashes, so a spreadsheet keeps it as text. */
    public static function identityNumber(?string $number): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $number);

        return strlen((string) $digits) === 13
            ? substr((string) $digits, 0, 5).'-'.substr((string) $digits, 5, 7).'-'.substr((string) $digits, 12)
            : $number;
    }

    /** The Hijri year today, used until the office picks another. */
    public static function currentYear(): int
    {
        if (class_exists(\IntlDateFormatter::class)) {
            $formatter = new \IntlDateFormatter('en_US@calendar=islamic-umalqura', \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, 'Asia/Karachi', \IntlDateFormatter::TRADITIONAL, 'yyyy');
            $year = (int) $formatter->format(now());
            if ($year > 1400) {
                return $year;
            }
        }

        // Without the calendar extension, close enough to pre-fill a box.
        return (int) floor((now()->year + now()->dayOfYear / 365 - 621.57) * 1.030685);
    }
}
