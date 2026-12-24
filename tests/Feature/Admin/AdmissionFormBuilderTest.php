<?php

use App\Models\AdmissionApplication;
use App\Models\AdmissionDocumentType;
use App\Models\AdmissionFormVersion;
use App\Models\Branch;
use App\Models\Tenant;
use App\Services\Admissions\AdmissionForm;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/** The madrasa's own admission form, and the settings that open and close it. */
beforeEach(function () {
    config(['madrasa.public_tenant_id' => null]);
    Storage::fake('private');
    $this->madrasa = admissionMadrasa('North Madrasa');
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    $this->owner->forceFill(['locale' => 'ur'])->save();
    openAs($this->owner, $this->madrasa);
});

/** The form as it stands, changed by the callback and saved again. */
function publishForm(Tenant $madrasa, callable $change): TestResponse
{
    $form = PublicTenant::run($madrasa, fn () => app(AdmissionForm::class)->current());

    return test()->put(route('admin.admission-settings.form'), $change($form));
}

function newField(string $type, string $label, array $more = []): array
{
    return ['type' => $type, 'visibility' => 'everyone', 'required' => false, 'label' => ['en' => $label, 'ur' => '', 'ar' => ''], ...$more];
}

/** Keys of the madrasa's own questions by their English words. */
function ownKeys(Tenant $madrasa): array
{
    return PublicTenant::run($madrasa, fn () => collect(app(AdmissionForm::class)->current()['sections'])->pluck('fields')->flatten(1)
        ->where('system', false)->mapWithKeys(fn (array $field): array => [$field['label']['en'] => $field])->all());
}

test('own questions of every kind are asked, checked and kept', function () {
    publishForm($this->madrasa, function (array $form): array {
        $form['sections'][] = ['title' => ['en' => 'Health', 'ur' => 'صحت', 'ar' => 'الصحة'], 'note' => null, 'fields' => [
            newField('text', 'Doctor', ['required' => true, 'max' => 20]),
            newField('number', 'Height', ['min' => 50, 'max' => 220]),
            newField('phone', 'Clinic phone'),
            newField('email', 'Clinic email'),
            newField('date', 'Last visit'),
            newField('textarea', 'Notes'),
            newField('select', 'Diet', ['options' => [['label' => ['en' => 'Any', 'ur' => '', 'ar' => '']], ['label' => ['en' => 'No milk', 'ur' => 'دودھ نہیں', 'ar' => '']]]]),
            newField('checkbox', 'Illnesses', ['options' => [['label' => ['en' => 'Asthma']], ['label' => ['en' => 'Allergy']]]]),
            newField('checkbox', 'Vaccinated', ['required' => true]),
            newField('file', 'Vaccine card', ['required' => true, 'kinds' => ['pdf'], 'max_kb' => 200]),
            newField('text', 'Office note', ['visibility' => 'office']),
            newField('text', 'Later', ['visibility' => 'hidden', 'required' => true]),
        ]];

        return $form;
    })->assertSessionHasNoErrors();

    $keys = ownKeys($this->madrasa);
    expect($keys)->toHaveCount(12)->and($keys['Doctor']['key'])->toStartWith('c_');
    $diet = array_column($keys['Diet']['options'], 'value');
    $this->get('/m/north-madrasa/apply')->assertInertia(fn (Assert $page) => $page->where('sections', fn ($sections) => collect($sections)->last()['title'] === 'صحت'
        && question($sections, $keys['Office note']['key']) === null && question($sections, $keys['Later']['key']) === null
        && question($sections, $keys['Diet']['key'])['options'][1]['label'] === 'دودھ نہیں'));

    $answer = fn (array $custom, array $files = []): array => familyForm($this->madrasa, [
        'custom' => collect($custom)->mapWithKeys(fn ($value, $name) => [($keys[$name]['key'] ?? $name) => $value])->all(),
        'files' => collect($files)->mapWithKeys(fn ($value, $name) => [$keys[$name]['key'] => $value])->all(),
    ]);
    $custom = fn (string $name): string => 'custom.'.$keys[$name]['key'];

    $this->post('/m/north-madrasa/apply', $answer([
        'Height' => 5, 'Clinic phone' => 'call me', 'Clinic email' => 'nope', 'Last visit' => '31-12-2020', 'Diet' => 'everything', 'Illnesses' => ['Flu'], 'Vaccinated' => '0', 'Doctor' => str_repeat('x', 21),
    ], ['Vaccine card' => UploadedFile::fake()->image('card.jpg')]))->assertSessionHasErrors([
        $custom('Doctor'), $custom('Height'), $custom('Clinic phone'), $custom('Clinic email'), $custom('Last visit'), $custom('Diet'), $custom('Illnesses').'.0', $custom('Vaccinated'),
        'files.'.$keys['Vaccine card']['key'],
    ]);
    // A program renamed to .pdf is judged by what is inside.
    $this->post('/m/north-madrasa/apply', $answer(['Doctor' => 'Dr. Noor', 'Vaccinated' => '1'], ['Vaccine card' => realUpload('card.pdf', '<?php echo 1;')]))
        ->assertSessionHasErrors('files.'.$keys['Vaccine card']['key']);
    expect(AdmissionApplication::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->post('/m/north-madrasa/apply', $answer([
        'Doctor' => 'Dr. Noor', 'Height' => 120, 'Diet' => $diet[1], 'Vaccinated' => '1', 'Office note' => 'from outside', 'invented' => 'x',
    ], ['Vaccine card' => UploadedFile::fake()->create('card.pdf', 50, 'application/pdf')]))->assertSessionHasNoErrors();
    $application = AdmissionApplication::query()->withoutGlobalScopes()->sole();
    expect($application->custom_fields)->toEqualCanonicalizing([$keys['Doctor']['key'] => 'Dr. Noor', $keys['Height']['key'] => 120, $keys['Diet']['key'] => $diet[1], $keys['Vaccinated']['key'] => '1'])
        ->and($application->documents()->withoutGlobalScopes()->sole()->field_key)->toBe($keys['Vaccine card']['key']);

    $this->get(route('admin.admission-applications.show', $application))->assertInertia(fn (Assert $page) => $page
        ->where('application.sections', fn ($sections) => collect($sections)->pluck('answers')->flatten(1)->firstWhere('key', $keys['Diet']['key'])['value'] === 'دودھ نہیں'));
});

test('built-in questions can be required, hidden and renamed, but the needed ones stay', function () {
    $change = fn (array $form, string $key, array $with): array => [...$form, 'sections' => array_map(fn (array $section): array => [
        ...$section, 'fields' => array_map(fn (array $field): array => $field['key'] === $key ? [...$field, ...$with] : $field, $section['fields']),
    ], $form['sections'])];
    publishForm($this->madrasa, fn (array $form): array => $change($change($change($form,
        'b_form', ['required' => true, 'label' => ['en' => 'NADRA number', 'ur' => 'نادرا نمبر', 'ar' => '']]),
        'previous_school', ['visibility' => 'hidden']),
        // The browser cannot free the form of a question that no application works without.
        'father_mobile', ['visibility' => 'hidden', 'required' => false, 'type' => 'text']))->assertSessionHasNoErrors();

    $this->get('/m/north-madrasa/apply')->assertInertia(fn (Assert $page) => $page->where('sections', fn ($sections) => question($sections, 'previous_school') === null
        && question($sections, 'b_form')['label'] === 'نادرا نمبر' && question($sections, 'father_mobile')['type'] === 'mobile'));
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['father_mobile' => '']))->assertSessionHasErrors(['b_form', 'father_mobile']);
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['b_form' => '123']))->assertSessionHasErrors('b_form');
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['b_form' => '3520212345671', 'previous_school' => 'Hidden School']))->assertSessionHasNoErrors();
    expect(AdmissionApplication::query()->withoutGlobalScopes()->sole()->getAttribute('previous_school'))->toBeNull();
});

test('a required question about the guardian is asked only when there is another guardian', function () {
    publishForm($this->madrasa, fn (array $form): array => [...$form, 'sections' => array_map(fn (array $section): array => [
        ...$section, 'fields' => array_map(fn (array $field): array => $field['key'] === 'guardian_mobile' ? [...$field, 'required' => true] : $field, $section['fields']),
    ], $form['sections'])])->assertSessionHasNoErrors();
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['guardian_name' => 'Uncle Saeed']))->assertSessionHasErrors('guardian_mobile');
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa))->assertSessionHasNoErrors();
});

test('a mistake is named in the words of the form, not of the software', function () {
    publishForm($this->madrasa, function (array $form): array {
        $form['sections'] = array_map(fn (array $section): array => [
            ...$section, 'fields' => array_map(fn (array $field): array => match ($field['key']) {
                'father_occupation' => [...$field, 'required' => true],
                'b_form' => [...$field, 'required' => true, 'label' => ['en' => 'NADRA number', 'ur' => 'نادرا نمبر', 'ar' => '']],
                default => $field,
            }, $section['fields']),
        ], $form['sections']);
        $form['sections'][0]['fields'][] = ['type' => 'text', 'visibility' => 'everyone', 'required' => true, 'label' => ['en' => 'Doctor', 'ur' => 'ڈاکٹر', 'ar' => '']];

        return $form;
    })->assertSessionHasNoErrors();
    $doctor = ownKeys($this->madrasa)['Doctor']['key'];
    $paper = documentType($this->madrasa, 'B_FORM_COPY');

    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['documents' => [$paper => realUpload('b-form.jpg', 'not a picture')]]))->assertSessionHasErrors();
    $said = session('errors')->getBag('default');
    $name = PublicTenant::run($this->madrasa, fn () => AdmissionDocumentType::query()->findOrFail($paper)->localName());
    expect($said->first('father_occupation'))->toContain(__('admissionPrint_father_occupation'))
        ->and($said->first('b_form'))->toContain('نادرا نمبر')
        ->and($said->first("custom.{$doctor}"))->toContain('ڈاکٹر')
        ->and($said->first("documents.{$paper}"))->toContain($name)
        ->and(implode(' ', $said->all()))->not->toMatch('/documents\.|custom\.|father occupation|b form/');
});

test('an application keeps the form it was sent with, and saved questions keep their key and kind', function () {
    publishForm($this->madrasa, function (array $form): array {
        $form['sections'][0]['fields'][] = newField('text', 'Nickname');

        return $form;
    })->assertSessionHasNoErrors();
    $key = ownKeys($this->madrasa)['Nickname']['key'];
    $application = application($this->madrasa, ['custom' => [$key => 'Alu']]);
    openAs($this->owner, $this->madrasa);

    publishForm($this->madrasa, function (array $form) use ($key): array {
        foreach ($form['sections'][0]['fields'] as $at => $field) {
            if ($field['key'] === $key) {
                $form['sections'][0]['fields'][$at]['type'] = 'number';
            }
        }

        return $form;
    })->assertSessionHasErrors('form');
    // Taken away: no longer asked, and still readable where it was answered.
    publishForm($this->madrasa, function (array $form) use ($key): array {
        $form['sections'][0]['fields'] = array_values(array_filter($form['sections'][0]['fields'], fn (array $field): bool => $field['key'] !== $key));

        return $form;
    })->assertSessionHasNoErrors();
    expect(AdmissionFormVersion::query()->withoutGlobalScopes()->pluck('version')->all())->toBe([1, 2])->and(ownKeys($this->madrasa))->toBe([]);
    $this->get(route('admin.admission-applications.show', $application))->assertInertia(fn (Assert $page) => $page
        ->where('application.sections.0.answers', fn ($answers) => collect($answers)->firstWhere('key', $key)['value'] === 'Alu'));
    $this->patch(route('admin.admission-applications.update', $application), familyForm($this->madrasa, ['custom' => []]))->assertSessionHasNoErrors();
    expect($application->fresh()->custom_fields)->toBe([$key => 'Alu']);
});

test('broken forms are refused', function () {
    $with = fn (array $field) => publishForm($this->madrasa, function (array $form) use ($field): array {
        $form['sections'][0]['fields'][] = $field;

        return $form;
    });
    $with(newField('text', ''))->assertSessionHasErrors('form');
    $with(newField('select', 'One choice', ['options' => [['label' => ['en' => 'Only']]]]))->assertSessionHasErrors('form');
    $with(newField('number', 'Upside down', ['min' => 9, 'max' => 2]))->assertSessionHasErrors('form');
    $with(newField('mobile', 'Not mine to add'))->assertSessionHasErrors('form');
    $with(newField('script', 'Unknown'))->assertSessionHasErrors();
    publishForm($this->madrasa, fn (array $form): array => ['sections' => array_slice($form['sections'], 1)])->assertSessionHasErrors('form');
    expect(AdmissionFormVersion::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('one madrasa’s form and settings are not another’s, and a branch admin only reads them', function () {
    $south = admissionMadrasa('South Madrasa');
    publishForm($this->madrasa, function (array $form): array {
        $form['sections'][0]['fields'][] = newField('text', 'Nickname', ['required' => true]);

        return $form;
    })->assertSessionHasNoErrors();
    expect(ownKeys($south))->toBe([]);
    application($south);

    $admin = member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, branchOf($this->madrasa, 'City'));
    openAs($admin, $this->madrasa);
    $this->get(route('admin.admission-settings.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canEdit', false));
    $this->put(route('admin.admission-settings.options', 'steps'), ['documents_required' => 1, 'assessment_required' => 0, 'interview_required' => 0, 'fee_required' => 0])->assertForbidden();
    $this->put(route('admin.admission-settings.form'), ['sections' => []])->assertForbidden();
    $this->post(route('admin.admission-settings.store', 'departments'), ['name' => 'X', 'code' => 'X', 'is_active' => 1, 'sort_order' => 0])->assertForbidden();
    $this->post(route('admin.admission-tests.store'), [])->assertForbidden();
});

test('days, places and ages in the settings close and open the website form', function () {
    $save = fn (string $section, array $values) => openAs($this->owner, $this->madrasa)->put(route('admin.admission-settings.options', $section), $values);
    $open = fn (bool $expected, ?string $reason = null) => $this->get('/m/north-madrasa/apply')->assertInertia(fn (Assert $page) => $page->where('open', $expected)
        ->where('closed', fn ($closed) => ($closed['reason'] ?? null) === $reason));
    $today = now('Asia/Karachi');

    $save('online', ['opens_on' => $today->copy()->addDay()->toDateString(), 'closed_message' => ['ur' => 'رمضان کے بعد آئیں']])->assertSessionHasNoErrors();
    $open(false, 'not_yet');
    $this->get('/m/north-madrasa/apply')->assertInertia(fn (Assert $page) => $page->where('closed.message', 'رمضان کے بعد آئیں'));
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa))->assertSessionHasErrors('student_name');
    $save('online', ['closes_on' => $today->copy()->subDay()->toDateString()])->assertSessionHasNoErrors();
    $open(false, 'over');
    $save('online', ['opens_on' => '2026-05-02', 'closes_on' => '2026-05-01'])->assertSessionHasErrors('closes_on');
    $save('online', ['max_applications' => 1])->assertSessionHasNoErrors();
    $open(true);
    application($this->madrasa);
    $open(false, 'full');

    $save('online', [])->assertSessionHasNoErrors();
    $save('general', ['min_age' => 6, 'max_age' => 9])->assertSessionHasNoErrors();
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['student_name' => 'Old', 'date_of_birth' => $today->copy()->subYears(12)->toDateString()]))->assertSessionHasErrors('date_of_birth');
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['student_name' => 'Small', 'date_of_birth' => $today->copy()->subYears(3)->toDateString()]))->assertSessionHasErrors('date_of_birth');
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['student_name' => 'Fits', 'date_of_birth' => $today->copy()->subYears(8)->toDateString()]))->assertSessionHasNoErrors();
});

test('only chosen branches and departments are offered, and agreements must be ticked', function () {
    [$city, $village, $town] = [branchOf($this->madrasa, 'City'), branchOf($this->madrasa, 'Village'), branchOf($this->madrasa, 'Town')];
    $foreign = owned(admissionMadrasa('South Madrasa'), Branch::class, ['name' => 'Far', 'is_active' => true]);
    openAs($this->owner, $this->madrasa);
    $options = fn (string $section): string => route('admin.admission-settings.options', $section);
    $this->put($options('general'), ['branch_ids' => [$foreign->id]])->assertSessionHasErrors('branch_ids.0');
    $this->put($options('general'), ['branch_ids' => [$city->id, $town->id]])->assertSessionHasNoErrors();
    $this->put($options('online'), ['documents_required' => 1, 'declarations' => [['text' => ['en' => 'I will bring the originals.']], ['text' => ['en' => ' ']]]])->assertSessionHasNoErrors();

    $key = $this->madrasa->fresh()->admission_settings['online']['declarations'][0]['key'];
    $this->get('/m/north-madrasa/apply')->assertInertia(fn (Assert $page) => $page->has('declarations', 1)->where('declarations.0.text', 'I will bring the originals.')
        ->where('sections', fn ($sections) => array_column(question($sections, 'branch_id')['options'], 'label') === ['City', 'Town']));
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['branch_id' => $village->id]))->assertSessionHasErrors(['branch_id', "declarations.{$key}", 'documents.'.documentType($this->madrasa, 'B_FORM_COPY')]);

    $papers = PublicTenant::run($this->madrasa, fn () => AdmissionDocumentType::query()->where('is_required', true)->pluck('id'))
        ->mapWithKeys(fn (int $id): array => [$id => UploadedFile::fake()->image("{$id}.jpg")])->all();
    $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['branch_id' => $city->id, 'documents' => $papers, 'declarations' => [$key => '1']]))->assertSessionHasNoErrors();
    expect(AdmissionApplication::query()->withoutGlobalScopes()->sole()->declared_at)->not->toBeNull();
});

test('number settings shape new numbers and leave old ones alone', function () {
    $put = fn (array $values) => $this->put(route('admin.admission-settings.options', 'numbers'), ['application_prefix' => 'A', 'student_digits' => 4, ...$values]);
    $put(['student_prefix' => 'DEA'])->assertSessionHasErrors('student_prefix');
    $put(['application_prefix' => 'A-1'])->assertSessionHasErrors('application_prefix');
    $put(['application_prefix' => 'nm', 'student_prefix' => 'nor', 'student_digits' => 5])->assertSessionHasNoErrors();
    $application = application($this->madrasa);
    expect($application->admission_number)->toMatch('/^NM\d\d-/');
    openAs($this->owner, $this->madrasa)->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();
    expect($application->fresh()->student()->withoutGlobalScopes()->sole()->admission_number)->toMatch("/^NOR-{$this->madrasa->id}-[\d-]+-00001$/");
});
