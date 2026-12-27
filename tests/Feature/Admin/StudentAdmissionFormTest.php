<?php

use App\Models\AdmissionApplication;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Admissions\AdmissionForm;
use App\Services\Admissions\AdmissionOptions;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** The admission form of a student on paper, from the menu of the student list. */
beforeEach(function () {
    config(['madrasa.public_tenant_id' => null]);
    Storage::fake('private');
});

/** The words on the paper, without the markup and with single spaces. */
function paperOf(User $reader, Student $student): string
{
    $html = openAs($reader, Tenant::query()->findOrFail($student->tenant_id))->get(route('admin.students.admission-form', $student))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();

    return (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) preg_replace(['/<style.*?<\/style>/s', '/<svg.*?<\/svg>/s', '/></'], ['', '', '> <'], (string) $html))));
}

test('the paper shows what the office wrote down, without the four answers the madrasa took off it', function () {
    $academy = academy();
    $academy['tenant']->forceFill(['tagline' => 'Knowledge and character', 'address' => 'Main Bazar, Swat', 'contact_phone' => '0946-123456', 'contact_email' => 'office@example.test'])->save();
    $class = classIn($academy, 'Qaida', ['branch_id' => $academy['north']->id]);
    $student = studentIn($class, 'Ali Khan', sectionIn($class, 'Blue'), [
        'admission_number' => 'DEA-1-0001', 'roll_number' => 'R-77', 'admission_date' => '2026-04-10', 'father_name' => 'Karim Khan', 'mother_name' => 'Amina Bibi', 'date_of_birth' => '2016-05-01',
        'b_form' => '35202-1234567-1', 'blood_group' => 'B+', 'phone' => '0300-1111111', 'email' => 'ali@example.test', 'nationality' => 'Pakistani', 'distinguishing_mark' => 'Mole on the cheek',
        'address' => 'Street 4, Mingora', 'city' => 'Mingora', 'district' => 'Swat District', 'emergency_contact' => '0333-5555555', 'study_program' => 'Hifz-ul-Quran',
        'previous_school' => 'Town School', 'previous_class' => 'Class 4', 'academic_qualification' => 'Primary', 'has_father_cnic_copy' => true, 'admission_approved_by' => 'Qari Saeed',
    ]);
    StudentGuardian::create([
        'student_id' => $student->id, 'name' => 'Karim Khan', 'relationship' => 'Father', 'phone' => '0300-2222222', 'whatsapp_number' => '0300-3333333', 'cnic' => '35202-7654321-9',
        'occupation' => 'Farmer', 'email' => 'karim@example.test', 'address' => 'Street 4, Mingora', 'is_primary' => true,
    ]);
    StudentDocument::create(['student_id' => $student->id, 'type' => 'other', 'title' => 'Vaccination card', 'file_path' => 'x', 'original_filename' => 'x.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1, 'uploaded_by' => $academy['owner']->id]);

    $paper = paperOf($academy['owner'], $student);

    expect($paper)->toContain('Student Admission Form - DEA-1-0001 - Ali Khan') // The name of the PDF.
        ->toContain('Academy', 'Knowledge and character', 'Main Bazar, Swat', '0946-123456 · office@example.test')
        ->toContain('Admission number DEA-1-0001 Admission date 10 April 2026 Academic session 2026-27')
        ->toContain('Student name Ali Khan Father name Karim Khan Date of birth 1 May 2016 Gender Male')
        ->toContain('B-Form number 35202-1234567-1 Student phone 0300-1111111', 'Nationality Pakistani', 'Email ali@example.test', 'Distinguishing mark Mole on the cheek')
        ->toContain('Class Qaida', 'Section Blue', 'Program Hifz-ul-Quran', 'Branch Academy North')
        ->toContain('Relationship Father', 'CNIC number 35202-7654321-9', 'Occupation Farmer', 'Mobile number 0300-2222222', 'WhatsApp number 0300-3333333', 'Email karim@example.test')
        ->toContain('Home address Street 4, Mingora', 'City or village Mingora', 'District Swat District', 'Emergency contact 0333-5555555')
        ->toContain('Previous school or madrasa Town School', 'Previous class Class 4', 'Education so far Primary')
        ->toContain('Vaccination card', 'I confirm that the information provided in this form is correct.', 'Approved by: Qari Saeed')
        // The madrasa wants these off the form, also when the record has them.
        ->not->toContain('Roll number')->not->toContain('R-77')->not->toContain('Mother')->not->toContain('Amina Bibi')
        ->not->toContain('Age at')->not->toContain('Blood')->not->toContain('B+')->not->toContain('Printed on')
        // The guardian lives with the student: the address is not written twice.
        ->and(substr_count($paper, 'Street 4, Mingora'))->toBe(1);
});

test('a question without an answer stays on the paper as an empty box, and nothing is made up for it', function () {
    $academy = academy();
    $student = studentIn(classIn($academy, 'Qaida'), 'Ali');
    StudentGuardian::create(['student_id' => $student->id, 'name' => 'Karim', 'relationship' => 'Father', 'phone' => '0300-2222222', 'is_primary' => true]);

    expect(paperOf($academy['owner'], $student))
        ->toContain('Date of birth Gender Male B-Form number Student phone 2 Admission details')
        ->toContain('Mobile number 0300-2222222 WhatsApp number 4 Address and contact')
        // Not every madrasa asks these.
        ->not->toContain('Religion')->not->toContain('Requested class')->not->toContain('Further information');
});

test('a description that the settings cut off in the middle of a word ends with its last whole sentence', function (string $tagline, string $printed) {
    $academy = academy();
    $academy['tenant']->forceFill(['tagline' => $tagline, 'address' => 'Main Bazar'])->save();

    expect(paperOf($academy['owner'], studentIn(classIn($academy, 'Qaida'), 'Ali')))->toContain("Academy {$printed} Main Bazar");
})->with([
    'cut off' => [str_repeat('We teach the Quran. ', 8).'We focus on deve', trim(str_repeat('We teach the Quran. ', 8))],
    'long but whole' => [str_repeat('a', 171).'. Done.', str_repeat('a', 171).'. Done.'],
    'one long sentence' => [str_repeat('word ', 35).'cut', str_repeat('word ', 35).'cut'],
    'short' => ['Knowledge. Character', 'Knowledge. Character'],
]);

test('what the family answered online is on the paper, but not what only the office sees', function () {
    $madrasa = admissionMadrasa('North Madrasa');
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    openAs($owner, $madrasa);
    $form = PublicTenant::run($madrasa, fn (): array => app(AdmissionForm::class)->current());
    $field = fn (string $label, string $visibility): array => ['type' => 'text', 'visibility' => $visibility, 'required' => false, 'label' => ['en' => $label, 'ur' => '', 'ar' => '']];
    $form['sections'][] = ['title' => ['en' => 'Health', 'ur' => '', 'ar' => ''], 'note' => null, 'fields' => [$field('Family doctor', 'everyone'), $field('Office note', 'office')]];
    $this->put(route('admin.admission-settings.form'), $form)->assertSessionHasNoErrors();
    $keys = PublicTenant::run($madrasa, fn () => collect(app(AdmissionForm::class)->current()['sections'])->pluck('fields')->flatten(1)->where('system', false)->pluck('key', 'label.en'));

    $this->post(route('admin.admission-applications.store'), familyForm($madrasa, [
        'special_requirements' => 'Needs glasses', 'father_cnic' => '35202-7654321-9',
        'guardian_name' => 'Saeed Khan', 'guardian_relationship' => 'Uncle', 'guardian_mobile' => '03217654321', 'guardian_address' => 'Street 9',
        'custom' => [$keys['Family doctor'] => 'Dr. Noor', $keys['Office note'] => 'Cannot pay the fee'],
        'documents' => [documentType($madrasa, 'B_FORM_COPY') => UploadedFile::fake()->image('b.jpg')],
    ]))->assertSessionHasNoErrors();
    $application = AdmissionApplication::query()->withoutGlobalScopes()->sole();
    expect($application->custom_fields)->toHaveCount(2);
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();
    PublicTenant::run($madrasa, fn () => app(AdmissionOptions::class)->save('online', ['declarations' => [
        ['key' => 'a', 'text' => ['en' => 'I accept the rules of the madrasa.', 'ur' => '', 'ar' => '']],
        ['key' => 'b', 'text' => ['en' => 'I will pay the fee on time.', 'ur' => '', 'ar' => '']],
    ]]));
    $student = Student::query()->withoutGlobalScopes()->sole();

    expect(paperOf($owner, $student))
        ->toContain('Parent or guardian — Uncle Name Saeed Khan', 'Address Street 9', 'Parent or guardian — Father Name Karim Khan', '35202-7654321-9')
        ->toContain('Family doctor Dr. Noor', 'Needs glasses')
        ->toContain('I accept the rules of the madrasa.', 'I will pay the fee on time.')->not->toContain('I confirm that')
        ->not->toContain('Office note')->not->toContain('Cannot pay the fee');

    // The B-form came with the application; the photo and the other papers did not.
    $html = $this->get(route('admin.students.admission-form', $student))->getContent();
    expect(substr_count($html, 'class="tick yes"'))->toBe(1)->and(substr_count($html, 'aria-label="Not received"'))->toBe(4);
});

test('in Urdu the paper runs from right to left, and typed text is never read as code', function () {
    $academy = academy();
    $academy['owner']->forceFill(['locale' => 'ur'])->save();
    $student = studentIn(classIn($academy, 'Qaida'), '<script>alert(1)</script>', null, ['study_program' => 'Nazra Quran', 'name_ur' => 'علی خان']);

    $html = openAs($academy['owner'], $academy['tenant'])->get(route('admin.students.admission-form', $student))->assertOk()->getContent();

    expect($html)->toContain('dir="rtl"', 'طالب علم کا داخلہ فارم', 'لڑکا', 'علی خان', '&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>alert(1)')->not->toContain('Student name')->not->toContain('Admission details');
});

test('only those who may see the papers of this student can open it', function () {
    $academy = academy();
    $student = studentIn(classIn($academy, 'North class', ['branch_id' => $academy['north']->id]), 'Ali', null, ['b_form' => '35202-1234567-1']);
    $homeless = studentIn(classIn($academy, 'No branch'), 'Bilal');
    $url = route('admin.students.admission-form', $student);
    $as = fn (User $user) => openAs($user, $academy['tenant']);

    $this->get($url)->assertRedirect(route('login'));
    $as($academy['northAdmin'])->get($url)->assertOk()->assertSee('35202-1234567-1');
    // Another branch, a student without a branch, and an admin without a branch.
    $as(member($academy['tenant'], Tenant::ROLE_BRANCH_ADMIN, $academy['south']))->get($url)->assertForbidden();
    $as($academy['northAdmin'])->get(route('admin.students.admission-form', $homeless))->assertForbidden();
    $as(member($academy['tenant'], Tenant::ROLE_BRANCH_ADMIN))->get($url)->assertForbidden();
    // An accountant sees the student, but no identity numbers.
    foreach ([Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] as $role) {
        $as(member($academy['tenant'], $role))->get($url)->assertForbidden();
    }

    $other = academy('Other');
    openAs($other['owner'], $other['tenant'])->get($url)->assertNotFound();
});
