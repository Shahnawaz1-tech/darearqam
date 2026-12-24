<?php

namespace App\Support;

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Support\Admissions\ApplicationRules;

/**
 * Numbers for "send on WhatsApp" links. The app only opens WhatsApp with the
 * message written; a person presses send, so nothing is sent or recorded here.
 */
final class WhatsApp
{
    /** The number as wa.me wants it (country code, no plus), or null if it cannot be messaged. */
    public static function number(?string $phone): ?string
    {
        $digits = ApplicationRules::normalMobile($phone);

        if ($digits === null) {
            return null;
        }
        // A Pakistani mobile, however it was typed.
        if (preg_match('/^03\d{9}$/', $digits) === 1) {
            return '92'.substr($digits, 1);
        }
        // A number abroad, written with its country code. A Pakistani landline is not one.
        $abroad = str_starts_with(trim((string) $phone), '+') || str_starts_with($digits, '00');
        $digits = (string) preg_replace('/^00/', '', $digits);

        return $abroad && preg_match('/^(?!92)[1-9]\d{7,14}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * The parent's number for a student: a guardian's WhatsApp number first,
     * then their phone numbers. The student's own phone is left out, as these
     * messages are for parents. Load the guardians with the primary one first.
     */
    public static function forParent(Student $student): ?string
    {
        $phones = [
            ...$student->guardians->map(fn (StudentGuardian $guardian): ?string => $guardian->whatsapp_number)->all(),
            $student->guardian_phone,
            ...$student->guardians->map(fn (StudentGuardian $guardian): ?string => $guardian->phone)->all(),
        ];

        foreach ($phones as $phone) {
            if (($number = self::number($phone)) !== null) {
                return $number;
            }
        }

        return null;
    }
}
