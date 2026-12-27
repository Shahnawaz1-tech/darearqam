<?php

namespace App\Services\Admissions;

use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocument;
use App\Models\AdmissionDocumentType;
use App\Models\AdmissionProvince;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\SessionClock;
use App\Services\StudentProfile;
use App\Support\Admissions\FormFields;
use App\Support\Admissions\PrintWords;
use App\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The admission form of one student on paper, to sign and keep in the file. The
 * browser prints it, so Urdu names and right-to-left text come out as they appear
 * on screen. A usual question without an answer stays on the paper as an empty
 * box, to be filled in by hand. Callers check that the reader may see the
 * student's private papers.
 *
 * @phpstan-type Cell array{label: string, value: string|null, wide: bool, ltr: bool}
 * @phpstan-type Part array{title: string, cells: list<Cell>}
 */
class AdmissionFormPrinter
{
    /** Answers of the application that have no place on the student's record. */
    private const ONLY_ON_APPLICATION = [
        'hifz_status', 'current_para', 'tajweed_level_id', 'previous_result', 'permanent_address',
        'wants_attendance_alerts', 'wants_fee_alerts', 'special_requirements', 'family_remarks', 'source',
    ];

    /** Kinds of papers uploaded on the student's page, by the code of the same paper in the admission settings. */
    private const UPLOADED_AS = ['photograph' => 'STUDENT_PHOTO', 'b_form' => 'B_FORM_COPY', 'previous_certificate' => 'PREVIOUS_CERTIFICATE'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly StudentProfile $profile,
        private readonly AdmissionForm $form,
        private readonly AdmissionDocuments $documents,
        private readonly AdmissionOptions $options,
        private readonly SessionClock $clock,
    ) {}

    public function page(Student $student, User $reader): Response
    {
        $tenant = $this->context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $who = $this->profile->identity($student);
        $application = $this->application($student, $reader);

        return response()
            ->view('documents.admission-form', [
                'tenant' => $tenant,
                'rtl' => in_array(app()->getLocale(), ['ur', 'ar'], true),
                'who' => $who,
                'numbers' => [
                    $this->cell(__('Admission number'), $who['admission_number'], ltr: true),
                    $this->cell(__('Roll number'), $who['roll_number'], ltr: true),
                    $this->cell(__('Admission date'), $this->date($who['admission_date'])),
                    $this->cell(__('Academic session'), $who['session']),
                ],
                'parts' => array_values(array_filter([
                    $this->child($student, $who),
                    $this->place($student, $who),
                    ...$this->guardians($student),
                    $this->address($student, $who),
                    $this->before($student),
                    $this->more($application),
                ], fn (array $part): bool => $part['cells'] !== [])),
                'papers' => $this->papers($student, $application, $who['photo'] !== null),
                'declarations' => $this->declarations(),
                'signedBy' => $student->getAttribute('parent_signature_name'),
                'approvedBy' => $student->getAttribute('admission_approved_by'),
                'printedOn' => $this->date($this->clock->today()),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    /** The application this student came with, when the reader may open it too. */
    private function application(Student $student, User $reader): ?AdmissionApplication
    {
        $application = $student->admissionApplications()->first();

        return $application !== null && Gate::forUser($reader)->allows('view', $application) ? $application : null;
    }

    /**
     * @param  array<string, mixed>  $who
     * @return Part
     */
    private function child(Student $student, array $who): array
    {
        $birth = $student->date_of_birth;
        $on = $student->admission_date ?? $this->clock->now();

        return ['title' => __('Student information'), 'cells' => [
            $this->cell(__('Student name'), $who['name']),
            $this->cell(__('Father name'), $who['father_name']),
            $this->cell(__('Mother name'), $student->getAttribute('mother_name')),
            $this->cell(__('Date of birth'), $this->date($who['date_of_birth'])),
            $this->cell(__('Age at admission (years)'), $birth === null || $birth->gt($on) ? null : (string) (int) $birth->diffInYears($on)),
            $this->cell(__('Gender'), $this->gender($who['gender'])),
            $this->cell(__('B-Form number'), $student->getAttribute('b_form'), ltr: true),
            $this->cell(__('Blood group'), $student->getAttribute('blood_group'), ltr: true),
            $this->cell(__('Student phone'), $who['phone'], ltr: true),
            ...$this->filled([
                $this->cell(__('Name in Urdu'), $who['name_ur']),
                $this->cell(__('Nationality'), $student->getAttribute('nationality')),
                $this->cell(__('Religion'), $student->getAttribute('religion')),
                $this->cell(__('Email'), $student->getAttribute('email'), ltr: true),
                $this->cell(__('Distinguishing mark'), $student->getAttribute('distinguishing_mark')),
            ]),
        ]];
    }

    /**
     * @param  array<string, mixed>  $who
     * @return Part
     */
    private function place(Student $student, array $who): array
    {
        $asked = $student->getAttribute('requested_class');

        return ['title' => __('Admission details'), 'cells' => [
            $this->cell(__('Class'), $who['class']),
            $this->cell(__('Section'), $who['section']),
            $this->cell(__('Program'), $this->named(AdmissionDepartment::class, $student->getAttribute('study_program') ?: $student->getAttribute('department'))),
            ...$this->filled([
                $this->cell(__('Branch'), $who['branch']),
                $this->cell(__('Requested class'), $asked === $who['class'] ? null : $asked),
                $this->cell(__('Teacher'), $who['teacher']),
                $this->cell(__('Registration number'), $who['registration_number'], ltr: true),
                $this->cell(__('Wifaq registration number'), $student->getAttribute('wifaq_registration_number'), ltr: true),
            ]),
        ]];
    }

    /** @return list<Part> One part for each person, the main contact first. */
    private function guardians(Student $student): array
    {
        $people = $this->profile->guardians($student, withId: true) ?: [[]];
        $several = count($people) > 1;

        return array_map(function (array $person) use ($student, $several): array {
            $relation = $this->relation($person['relationship'] ?? null);
            $address = $person['address'] ?? null;

            return ['title' => __('Parent or guardian').($several && $relation !== null ? " — {$relation}" : ''), 'cells' => [
                $this->cell(__('Name'), $person['name'] ?? null),
                $this->cell(__('Relationship'), $relation),
                $this->cell(__('CNIC number'), $person['cnic'] ?? null, ltr: true),
                $this->cell(__('Occupation'), $person['occupation'] ?? null),
                $this->cell(__('Mobile number'), $person['phone'] ?? null, ltr: true),
                // As it was written down: the profile falls back to the mobile number, a form does not.
                $this->cell(__('WhatsApp number'), $student->guardians->firstWhere('id', $person['id'] ?? null)?->getAttribute('whatsapp_number'), ltr: true),
                ...$this->filled([
                    $this->cell(__('Email'), $person['email'] ?? null, ltr: true),
                    $this->cell(__('Address'), $address === $student->getAttribute('address') ? null : $address, wide: true),
                ]),
            ]];
        }, $people);
    }

    /**
     * @param  array<string, mixed>  $who
     * @return Part
     */
    private function address(Student $student, array $who): array
    {
        $emergency = $student->getAttribute('emergency_contact')
            ?: $student->guardians->sortByDesc('is_primary')->pluck('emergency_contact')->first(fn (?string $number): bool => filled($number));

        return ['title' => __('Address and contact'), 'cells' => [
            $this->cell(__('Home address'), $student->getAttribute('address'), wide: true),
            $this->cell(__('City or village'), $who['city']),
            $this->cell(__('District'), $student->getAttribute('district')),
            $this->cell(__('Emergency contact'), $emergency, ltr: true),
            ...$this->filled([
                $this->cell(__('Province'), $this->named(AdmissionProvince::class, $student->getAttribute('province'))),
                $this->cell(__('Country'), $student->getAttribute('country')),
            ]),
        ]];
    }

    /** @return Part */
    private function before(Student $student): array
    {
        return ['title' => __('Previous education'), 'cells' => [
            $this->cell(__('Previous school or madrasa'), $student->getAttribute('previous_school')),
            $this->cell(__('Previous class'), $student->getAttribute('previous_class')),
            $this->cell(__('Education so far'), $student->getAttribute('academic_qualification')),
            ...$this->filled([
                $this->cell(__('Previous session'), $student->getAttribute('previous_session')),
                $this->cell(__('Previous registration number'), $student->getAttribute('previous_registration_number'), ltr: true),
            ]),
        ]];
    }

    /** @return Part What else the family answered, with the questions the madrasa added itself. */
    private function more(?AdmissionApplication $application): array
    {
        $locale = app()->getLocale();
        $known = FormFields::all();
        $cells = [];

        foreach ($application === null ? [] : $this->form->read($application, forFamily: true) as $section) {
            foreach ($section['answers'] as $answer) {
                if (isset($known[$answer['key']]) && ! in_array($answer['key'], self::ONLY_ON_APPLICATION, true)) {
                    continue;
                }
                $cells[] = $this->cell(
                    $answer['label'] ?? PrintWords::of($answer['key'], $locale) ?? $answer['key'],
                    PrintWords::answer($answer, $locale),
                    wide: $answer['type'] === 'textarea',
                    ltr: in_array($answer['type'], ['phone', 'mobile', 'email', 'cnic'], true),
                );
            }
        }

        return ['title' => __('Further information'), 'cells' => $this->filled($cells)];
    }

    /**
     * The papers this madrasa asks for, and whether each is in the file.
     *
     * @return list<array{name: string, received: bool}>
     */
    private function papers(Student $student, ?AdmissionApplication $application, bool $hasPhoto): array
    {
        $uploads = $student->documents()->get();
        $codes = array_filter([
            'STUDENT_PHOTO' => $hasPhoto || $student->getAttribute('has_two_photos'),
            'B_FORM_COPY' => $student->getAttribute('has_b_form_copy'),
            'FATHER_CNIC_COPY' => $student->getAttribute('has_father_cnic_copy'),
            'PREVIOUS_CERTIFICATE' => $student->getAttribute('has_previous_certificate'),
        ]);
        $codes += array_flip(array_intersect_key(self::UPLOADED_AS, array_flip($uploads->pluck('type')->all())));
        $sent = $application === null ? collect()
            : $application->documents()->current()->whereNotIn('status', AdmissionDocument::REFUSED)->pluck('document_type_id');

        $asked = $this->documents->types()->map(fn (AdmissionDocumentType $type): array => [
            'name' => $type->localName(),
            'received' => isset($codes[$type->code]) || $sent->contains($type->id),
        ]);
        $others = $uploads->reject(fn (StudentDocument $upload): bool => isset(self::UPLOADED_AS[$upload->type]))
            ->map(fn (StudentDocument $upload): array => ['name' => (string) $upload->title, 'received' => true]);

        return [...$asked, ...$others];
    }

    /** @return list<string> What the family signs: the madrasa's own words from the admission settings, if it wrote any. */
    private function declarations(): array
    {
        return array_values(array_filter(array_map(
            fn (array $item): string => AdmissionOptions::text($item['text']), $this->options->declarations(),
        ))) ?: [__('I confirm that the information provided in this form is correct.')];
    }

    /** @return Cell */
    private function cell(string $label, mixed $value, bool $wide = false, bool $ltr = false): array
    {
        return ['label' => $label, 'value' => filled($value) ? (string) $value : null, 'wide' => $wide, 'ltr' => $ltr];
    }

    /**
     * Questions that not every madrasa asks: on the paper only with an answer.
     *
     * @param  list<Cell>  $cells
     * @return list<Cell>
     */
    private function filled(array $cells): array
    {
        return array_values(array_filter($cells, fn (array $cell): bool => $cell['value'] !== null));
    }

    private function date(?string $day): ?string
    {
        return $day === null ? null : PrintWords::answer(['type' => 'date', 'value' => $day], app()->getLocale());
    }

    /** In English a form says "Male", where the other languages say "boy". */
    private function gender(?string $gender): ?string
    {
        $locale = app()->getLocale();

        return match ($gender) {
            'male' => $locale === 'en' ? 'Male' : PrintWords::of('gender_male', $locale),
            'female' => $locale === 'en' ? 'Female' : PrintWords::of('gender_female', $locale),
            'other' => (string) __('Other'),
            default => null,
        };
    }

    /** The usual relations in the reader's language, any other as it was typed. */
    private function relation(?string $relation): ?string
    {
        return match (mb_strtolower(trim((string) $relation))) {
            '' => null,
            'father' => (string) __('Father'),
            'mother' => (string) __('Mother'),
            'guardian' => (string) __('Guardian'),
            default => $relation,
        };
    }

    /**
     * The record keeps the English name of a program or province. The admission
     * settings know it in the reader's language.
     *
     * @param  class-string<AdmissionDepartment>|class-string<AdmissionProvince>  $catalog
     */
    private function named(string $catalog, ?string $name): ?string
    {
        return blank($name) ? null : ($catalog::query()->where('name', $name)->first()?->localName() ?? $name);
    }
}
