<?php

namespace App\Support\Admissions;

use App\Models\AdmissionApplication;

/**
 * The questions the application already has a place for. A madrasa may rename,
 * move, hide or require them, but not change what kind of answer they take.
 *
 * "fixed" questions are always asked, because no application works without
 * them. "auto" ones are asked only when there is something to choose.
 *
 * @phpstan-type Field array{type: string, section: string, visibility: string, required: bool, fixed?: bool, auto?: bool, max?: int, choices?: string, when?: array<string, string>}
 */
final class FormFields
{
    public const SECTIONS = ['child', 'study', 'before', 'family', 'guardian', 'address', 'more'];

    /** What a madrasa may add itself. */
    public const CUSTOM_TYPES = ['text', 'textarea', 'number', 'date', 'email', 'phone', 'select', 'radio', 'checkbox', 'file'];

    public const VISIBILITIES = ['everyone', 'office', 'hidden'];

    /** Saved encrypted, and never in the history or an export. */
    public const PRIVATE = ['b_form', 'father_cnic', 'guardian_cnic'];

    /**
     * @param  array{visibility?: string, required?: bool, fixed?: bool, auto?: bool, max?: int, choices?: string}  $more
     * @return Field
     */
    private static function ask(string $section, string $type, array $more = []): array
    {
        return $more + ['type' => $type, 'section' => $section, 'visibility' => 'everyone', 'required' => false];
    }

    /** @return array<string, Field> By column of admission_applications. */
    public static function all(): array
    {
        $ask = self::ask(...);
        $must = ['required' => true, 'fixed' => true];
        $office = ['visibility' => 'office'];
        $hidden = ['visibility' => 'hidden'];

        return [
            'student_name' => $ask('child', 'text', [...$must, 'max' => 100]),
            'student_name_ur' => $ask('child', 'text', ['max' => 150]),
            'father_name' => $ask('child', 'text', [...$must, 'max' => 100]),
            'date_of_birth' => $ask('child', 'date', $must),
            'gender' => $ask('child', 'select', [...$must, 'choices' => 'gender']),
            'b_form' => $ask('child', 'cnic'),
            'blood_group_id' => $ask('child', 'select', [...$hidden, 'choices' => 'blood_groups']),
            'nationality' => $ask('child', 'text', [...$hidden, 'max' => 80]),

            'academic_session_id' => $ask('study', 'select', [...$must, 'auto' => true, 'choices' => 'sessions']),
            'branch_id' => $ask('study', 'select', [...$must, 'auto' => true, 'choices' => 'branches']),
            'department_id' => $ask('study', 'select', [...$must, 'auto' => true, 'choices' => 'departments']),
            'class_id' => $ask('study', 'select', ['auto' => true, 'choices' => 'classes']),
            'section_id' => $ask('study', 'select', [...$office, 'auto' => true, 'choices' => 'sections']),
            'hifz_status' => $ask('study', 'select', [...$must, 'choices' => 'hifz']),
            'current_para' => $ask('study', 'number', ['when' => ['hifz_status' => 'in_progress']]),
            'tajweed_level_id' => $ask('study', 'select', ['auto' => true, 'choices' => 'tajweed_levels']),
            'admission_date' => $ask('study', 'date', $office),

            'previous_madrasa' => $ask('before', 'text', ['max' => 150]),
            'previous_school' => $ask('before', 'text', ['max' => 150]),
            'previous_class' => $ask('before', 'text', ['max' => 100]),
            'previous_education' => $ask('before', 'text', ['max' => 150]),
            'previous_result' => $ask('before', 'text', ['max' => 500]),

            'father_mobile' => $ask('family', 'mobile', $must),
            'father_email' => $ask('family', 'email', ['max' => 150]),
            'father_cnic' => $ask('family', 'cnic'),
            'father_occupation' => $ask('family', 'text', ['max' => 100]),

            'guardian_name' => $ask('guardian', 'text', ['max' => 100]),
            'guardian_relationship' => $ask('guardian', 'text', ['max' => 50]),
            'guardian_mobile' => $ask('guardian', 'mobile'),
            'guardian_email' => $ask('guardian', 'email', ['max' => 150]),
            'guardian_cnic' => $ask('guardian', 'cnic'),
            'guardian_address' => $ask('guardian', 'textarea', ['max' => 500]),

            'current_address' => $ask('address', 'textarea', [...$must, 'max' => 500]),
            'permanent_address' => $ask('address', 'textarea', [...$hidden, 'max' => 500]),
            'city_name' => $ask('address', 'text', ['max' => 80, 'choices' => 'cities']),
            'district_name' => $ask('address', 'text', ['max' => 80, 'choices' => 'districts']),
            'province_id' => $ask('address', 'select', [...$hidden, 'auto' => true, 'choices' => 'provinces']),
            'guardian_whatsapp' => $ask('address', 'mobile'),
            'emergency_contact' => $ask('address', 'mobile'),

            'wants_attendance_alerts' => $ask('more', 'yesno'),
            'wants_fee_alerts' => $ask('more', 'yesno'),
            'special_requirements' => $ask('more', 'textarea', ['max' => 1000]),
            'family_remarks' => $ask('more', 'textarea', ['max' => 1000]),
            'source' => $ask('more', 'select', ['choices' => 'sources']),
        ];
    }

    /**
     * Choices that never change. Their words come from the translations.
     *
     * @return list<string>|null
     */
    public static function values(string $choices): ?array
    {
        return match ($choices) {
            'gender' => ['male', 'female'],
            'hifz' => AdmissionApplication::HIFZ,
            'sources' => AdmissionApplication::SOURCES,
            default => null,
        };
    }

    /**
     * These name another person than the father. Without a name there is no such person.
     *
     * @return list<string>
     */
    public static function guardianOnly(): array
    {
        return ['guardian_relationship', 'guardian_mobile', 'guardian_email', 'guardian_cnic', 'guardian_address'];
    }
}
