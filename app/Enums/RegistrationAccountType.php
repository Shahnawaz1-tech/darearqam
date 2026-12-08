<?php

namespace App\Enums;

enum RegistrationAccountType: string
{
    case Student = 'student';
    case Parent = 'parent';
    case Teacher = 'teacher';
    case Staff = 'staff';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }
}
