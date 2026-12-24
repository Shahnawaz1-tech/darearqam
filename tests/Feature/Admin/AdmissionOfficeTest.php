<?php

use App\Models\AdmissionApplication;
use App\Models\ContactInquiry;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Admissions\AdmissionConversion;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/** Applications written in the office, and what becomes of them as students. */
beforeEach(function () {
    config(['madrasa.public_tenant_id' => null]);
    Storage::fake('private');
    $this->madrasa = admissionMadrasa('North Madrasa');
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
});

function stored(): AdmissionApplication
{
    return AdmissionApplication::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

test('the office records a paper application under the same rules as the website', function () {
    openAs($this->owner, $this->madrasa);
    $store = route('admin.admission-applications.store');
    $this->get(route('admin.admission-applications.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/admission-application-form')->where('application', null)->has('documents', 5)
        ->where('sections', fn ($sections) => question($sections, 'admission_date') !== null));

    $this->post($store, familyForm($this->madrasa, ['father_mobile' => '12', 'gender' => 'other', 'student_name' => '', 'hifz_status' => 'maybe']))
        ->assertSessionHasErrors(['father_mobile', 'gender', 'student_name', 'hifz_status']);
    expect(AdmissionApplication::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->post($store, familyForm($this->madrasa, [
        'student_name_ur' => 'علی خان', 'b_form' => '3520212345671', 'father_cnic' => '35202-7654321-9', 'father_occupation' => 'Farmer', 'father_email' => 'Karim@Example.test',
        'city_name' => 'Lahore', 'district_name' => 'Lahore', 'previous_school' => 'Town School', 'previous_madrasa' => 'Old Madrasa', 'source' => 'visit',
        'special_requirements' => 'Needs glasses', 'family_remarks' => 'Morning only', 'wants_fee_alerts' => '1', 'wants_attendance_alerts' => '0', 'admission_date' => now()->toDateString(),
        'documents' => [documentType($this->madrasa, 'B_FORM_COPY') => UploadedFile::fake()->create('b.pdf', 20, 'application/pdf')],
        'tenant_id' => 999, 'status' => 'approved', 'admission_number' => 'MINE-1', 'channel' => 'online',
    ]))->assertSessionHasNoErrors()->assertRedirect(route('admin.admission-applications.show', stored()));

    $application = stored();
    expect($application->only(['tenant_id', 'status', 'channel', 'created_by_id', 'student_name_ur', 'b_form', 'father_cnic', 'father_email', 'source', 'wants_fee_alerts', 'wants_attendance_alerts', 'city_name']))->toBe([
        'tenant_id' => $this->madrasa->id, 'status' => 'pending', 'channel' => 'office', 'created_by_id' => $this->owner->id, 'student_name_ur' => 'علی خان',
        'b_form' => '35202-1234567-1', 'father_cnic' => '35202-7654321-9', 'father_email' => 'karim@example.test', 'source' => 'visit',
        'wants_fee_alerts' => true, 'wants_attendance_alerts' => false, 'city_name' => 'Lahore',
    ])->and($application->admission_number)->toMatch('/^A\d\d-[2-9A-HJ-NP-Z]{6}$/')
        ->and(DB::table('admission_applications')->value('b_form'))->not->toContain('1234567')
        ->and($application->documents()->withoutGlobalScopes()->count())->toBe(1);
});

test('nothing is written down that nobody was asked', function () {
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.store'), familyForm($this->madrasa))->assertSessionHasNoErrors();

    expect(stored()->nationality)->toBeNull();
    $this->get(route('admin.admission-applications.show', stored()))->assertOk()->assertDontSee('Pakistani');
});

test('a family that was not asked about alerts still gets them, and a no is kept', function (array $said, bool $told) {
    $application = application($this->madrasa, $said);
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();

    expect(StudentGuardian::query()->withoutGlobalScopes()->sole()->only(['can_receive_fee_alerts', 'can_receive_attendance_alerts']))
        ->toBe(['can_receive_fee_alerts' => $told, 'can_receive_attendance_alerts' => $told]);
})->with([
    'not asked, as before this question existed' => [[], true],
    'no' => [['wants_fee_alerts' => '0', 'wants_attendance_alerts' => '0'], false],
]);

test('the list is narrowed by several states and by days of the madrasa', function () {
    // 20:30 UTC on the 10th is already the 11th in Lahore.
    foreach (['Ali' => ['pending', '2026-03-10 20:30:00'], 'Bilal' => ['under_review', '2026-03-10 09:00:00'], 'Danish' => ['rejected', '2026-03-11 09:00:00']] as $name => [$status, $at]) {
        $application = application($this->madrasa, ['student_name' => $name]);
        DB::table('admission_applications')->where('id', $application->id)->update(['status' => $status, 'submitted_at' => $at]);
    }
    $this->madrasa->forceFill(['timezone' => 'Asia/Karachi'])->save();
    openAs($this->owner, $this->madrasa);
    $names = function (array $filters): array {
        $page = $this->get(route('admin.admission-applications.index', $filters))->assertOk()->viewData('page');

        return collect($page['props']['applications']['data'])->pluck('student')->sort()->values()->all();
    };

    expect($names(['status' => 'pending,under_review']))->toBe(['Ali', 'Bilal'])
        ->and($names(['status' => 'rejected']))->toBe(['Danish'])
        ->and($names(['from' => '2026-03-11']))->toBe(['Ali', 'Danish'])
        ->and($names(['to' => '2026-03-10']))->toBe(['Bilal']);
    $this->get(route('admin.admission-applications.index', ['status' => 'pending,nonsense']))->assertSessionHasErrors('status');
});

test('the admission form starts with today for an accepted child', function () {
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();

    $this->get(route('admin.admission.create', ['student_id' => stored()->student_id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('admissionStudent.admission_date', PublicTenant::run($this->madrasa, fn () => app(TenantContext::class)->today()->toDateString())));
});

test('a draft needs only a name, and is checked in full before it is sent', function () {
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.store'), ['draft' => 1, 'student_name' => ''])->assertSessionHasErrors('student_name');
    $this->post(route('admin.admission-applications.store'), ['draft' => 1, 'student_name' => 'Bilal'])->assertSessionHasNoErrors();
    $draft = stored();
    expect($draft->only(['status', 'submitted_at']))->toBe(['status' => 'draft', 'submitted_at' => null]);

    // Nothing but finishing it is possible.
    $this->post(route('admin.admission-applications.accept', $draft))->assertSessionHasErrors('status');
    $this->patch(route('admin.admission-applications.status', $draft), ['status' => 'under_review'])->assertSessionHasErrors('status');
    $update = route('admin.admission-applications.update', $draft);
    $this->patch($update, ['draft' => 1, 'student_name' => 'Bilal Ahmed', 'father_name' => 'Ahmed'])->assertSessionHasNoErrors();
    $this->patch($update, ['student_name' => 'Bilal Ahmed', 'father_name' => 'Ahmed'])->assertSessionHasErrors(['date_of_birth', 'father_mobile']);
    expect($draft->fresh()->status)->toBe('draft');
    $this->patch($update, familyForm($this->madrasa, ['student_name' => 'Bilal Ahmed']))->assertSessionHasNoErrors();
    expect($draft->fresh()->status)->toBe('pending')->and($draft->fresh()->submitted_at)->not->toBeNull();
});

test('a branch admin writes only for the own branch, and one without a branch writes nothing', function () {
    [$city, $village] = [branchOf($this->madrasa, 'City'), branchOf($this->madrasa, 'Village')];
    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa)
        ->post(route('admin.admission-applications.store'), familyForm($this->madrasa, ['branch_id' => $village->id]))->assertSessionHasNoErrors();
    expect(stored()->branch_id)->toBe($city->id);

    // A class of the other branch does not fit an application of this one.
    $other = admissionClass($this->madrasa, $village);
    $this->patch(route('admin.admission-applications.update', stored()), familyForm($this->madrasa, ['class_id' => $other['class']]))->assertSessionHasErrors('class_id');

    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN), $this->madrasa)
        ->post(route('admin.admission-applications.store'), familyForm($this->madrasa))->assertForbidden();
    openAs(member($this->madrasa, Tenant::ROLE_STAFF), $this->madrasa)
        ->post(route('admin.admission-applications.store'), familyForm($this->madrasa))->assertForbidden();
    expect(AdmissionApplication::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('an inquiry becomes an application once, and another madrasa’s inquiry never does', function () {
    $inquiry = owned($this->madrasa, ContactInquiry::class, ['name' => 'Karim Khan', 'phone' => '03001234567', 'topic' => 'admission', 'message' => 'Any places?', 'status' => 'new']);
    $foreign = owned(admissionMadrasa('South Madrasa'), ContactInquiry::class, ['name' => 'Someone', 'phone' => '03009999999', 'topic' => 'admission', 'message' => 'Secret', 'status' => 'new']);
    openAs($this->owner, $this->madrasa);

    $this->get(route('admin.admission-applications.create', ['inquiry' => $foreign->id]))->assertInertia(fn (Assert $page) => $page->where('inquiry', null)->where('values', []));
    $this->get(route('admin.admission-applications.create', ['inquiry' => $inquiry->id]))->assertInertia(fn (Assert $page) => $page
        ->where('values.father_name', 'Karim Khan')->where('values.father_mobile', '03001234567')->where('inquiry.message', 'Any places?'));
    $this->post(route('admin.admission-applications.store'), familyForm($this->madrasa, ['contact_inquiry_id' => $foreign->id]))->assertSessionHasErrors('contact_inquiry_id');
    $this->post(route('admin.admission-applications.store'), familyForm($this->madrasa, ['contact_inquiry_id' => $inquiry->id]))->assertSessionHasNoErrors();
    expect(stored()->contact_inquiry_id)->toBe($inquiry->id)->and(DB::table('contact_inquiries')->where('id', $inquiry->id)->value('status'))->toBe('resolved');
    $this->get(route('admin.contact-inquiries.index'))->assertInertia(fn (Assert $page) => $page->where('inquiries.data.0.application_id', stored()->id));
});

test('the same child is not written down twice while an application is open', function () {
    $first = application($this->madrasa, ['b_form' => '35202-1234567-1']);
    openAs($this->owner, $this->madrasa);
    $store = route('admin.admission-applications.store');
    $this->post($store, familyForm($this->madrasa))->assertSessionHasErrors('student_name');
    // Another spelling and phone, but the same B-form number.
    $this->post($store, familyForm($this->madrasa, ['student_name' => 'Alee', 'father_mobile' => '03111111111', 'b_form' => '3520212345671']))->assertSessionHasErrors('b_form');
    expect(session('errors')->first('b_form'))->toContain($first->admission_number);

    // Refused this year, applies again the next.
    $this->patch(route('admin.admission-applications.status', $first), ['status' => 'rejected', 'message' => 'No places left.'])->assertSessionHasNoErrors();
    $this->post($store, familyForm($this->madrasa, ['b_form' => '35202-1234567-1']))->assertSessionHasNoErrors();
    $this->patch(route('admin.admission-applications.status', $first), ['status' => 'under_review'])->assertSessionHasErrors('status');
    expect($first->fresh()->status)->toBe('rejected');
});

test('accepting carries every answer over, with the father and another guardian as two people', function () {
    $place = admissionClass($this->madrasa);
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.store'), familyForm($this->madrasa, [
        'student_name_ur' => 'علی خان', 'b_form' => '35202-1234567-1', 'father_cnic' => '35202-7654321-9', 'father_occupation' => 'Farmer', 'father_email' => 'father@example.test',
        'guardian_name' => 'Uncle Saeed', 'guardian_relationship' => 'Uncle', 'guardian_mobile' => '03217654321', 'guardian_email' => 'uncle@example.test', 'guardian_cnic' => '35202-1111111-3',
        'guardian_address' => 'Street 9', 'guardian_whatsapp' => '03217654322', 'emergency_contact' => '03335555555', 'wants_attendance_alerts' => '1', 'wants_fee_alerts' => '0',
        'city_name' => 'Lahore', 'district_name' => 'Kasur', 'previous_school' => 'Town School', 'previous_madrasa' => 'Old Madrasa', 'previous_class' => '5', 'class_id' => $place['class'],
    ]))->assertSessionHasNoErrors();
    $this->post(route('admin.admission-applications.accept', stored()))->assertSessionHasNoErrors();

    $student = Student::query()->withoutGlobalScopes()->sole();
    expect($student->only(['name_ur', 'b_form', 'city', 'district', 'previous_school', 'previous_class', 'class_id', 'status', 'emergency_contact']))->toBe([
        'name_ur' => 'علی خان', 'b_form' => '35202-1234567-1', 'city' => 'Lahore', 'district' => 'Kasur', 'previous_school' => 'Town School / Old Madrasa',
        'previous_class' => '5', 'class_id' => null, 'status' => 'pending_admission', 'emergency_contact' => '03335555555',
    ])->and($student->admission_number)->toMatch('/-\d{4}$/')
        ->and(DB::table('student_hifz_enrollments')->where('student_id', $student->id)->value('hifz_program'))->toBeTruthy();
    [$guardian, $father] = StudentGuardian::query()->withoutGlobalScopes()->orderByDesc('is_primary')->get()->all();
    expect($guardian->only(['name', 'relationship', 'phone', 'email', 'cnic', 'whatsapp_number', 'address', 'is_primary', 'can_receive_attendance_alerts', 'can_receive_fee_alerts']))->toBe([
        'name' => 'Uncle Saeed', 'relationship' => 'Uncle', 'phone' => '03217654321', 'email' => 'uncle@example.test', 'cnic' => '35202-1111111-3',
        'whatsapp_number' => '03217654322', 'address' => 'Street 9', 'is_primary' => true, 'can_receive_attendance_alerts' => true, 'can_receive_fee_alerts' => false,
    ])->and($father->only(['name', 'relationship', 'phone', 'email', 'cnic', 'occupation', 'is_primary']))->toBe([
        'name' => 'Karim Khan', 'relationship' => 'Father', 'phone' => '03001234567', 'email' => 'father@example.test', 'cnic' => '35202-7654321-9', 'occupation' => 'Farmer', 'is_primary' => false,
    ]);
    // The class the family asked for is offered, not decided.
    $this->get(route('admin.admission.create', ['student_id' => $student->id]))->assertInertia(fn (Assert $page) => $page->where('admissionStudent.class_id', (string) $place['class']));
});

test('a sister with the same father’s phone is admitted too', function () {
    $place = admissionClass($this->madrasa);
    openAs($this->owner, $this->madrasa);
    foreach (['Ali Khan', 'Sara Khan'] as $name) {
        $this->post(route('admin.admission-applications.store'), familyForm($this->madrasa, ['student_name' => $name]))->assertSessionHasNoErrors();
        $this->post(route('admin.admission-applications.accept', stored()))->assertSessionHasNoErrors();
        $student = Student::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->patch(route('admin.students.update', $student), finishForm($student, $place))->assertSessionHasNoErrors();
        expect($student->fresh()->status)->toBe('active');
    }
    expect(Student::query()->withoutGlobalScopes()->pluck('phone')->all())->toBe(['03001234567', null])
        ->and(StudentGuardian::query()->withoutGlobalScopes()->pluck('phone')->unique()->all())->toBe(['03001234567']);
});

test('a child who already studies here is not made a second time', function () {
    $student = owned($this->madrasa, Student::class, ['name' => 'Ali Khan', 'father_name' => 'Karim Khan', 'date_of_birth' => '2015-04-02', 'b_form' => '35202-1234567-1', 'status' => 'active']);
    $application = application($this->madrasa, ['b_form' => '35202-1234567-1']);
    openAs($this->owner, $this->madrasa);
    $accept = route('admin.admission-applications.accept', $application);

    $this->get(route('admin.admission-applications.show', $application))->assertInertia(fn (Assert $page) => $page
        ->where('lookalikes.0.id', $student->id)->where('lookalikes.0.same_b_form', true)->where('lookalikes.0.can_return', false));
    $this->post($accept)->assertSessionHasErrors('student_id');
    $this->post($accept, ['different' => 1])->assertSessionHasErrors('student_id');
    $this->post($accept, ['student_id' => $student->id])->assertSessionHasErrors('student_id');
    $this->post($accept, ['student_id' => 99999])->assertSessionHasErrors('student_id');
    expect(Student::query()->withoutGlobalScopes()->count())->toBe(1)->and($application->fresh()->status)->toBe('pending');
});

test('a child with the same name and birthday needs a word from the office', function () {
    owned($this->madrasa, Student::class, ['name' => 'Ali Khan', 'father_name' => 'Karim Khan', 'date_of_birth' => '2015-04-02', 'status' => 'active']);
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasErrors('student_id');
    $this->post(route('admin.admission-applications.accept', $application), ['different' => 1])->assertSessionHasNoErrors();
    expect(Student::query()->withoutGlobalScopes()->count())->toBe(2);
});

test('a former student comes back with the same record, number and class history', function () {
    $place = admissionClass($this->madrasa);
    $student = owned($this->madrasa, Student::class, ['name' => 'Ali Khan', 'father_name' => 'Karim Khan', 'date_of_birth' => '2015-04-02', 'status' => 'withdrawn', 'admission_number' => 'OLD-7', 'class_id' => $place['class'], 'academic_year' => '2026-27', 'roll_number' => '4']);
    DB::table('student_enrollments')->insert(['tenant_id' => $this->madrasa->id, 'student_id' => $student->id, 'class_id' => $place['class'], 'academic_year' => '2026-27', 'status' => 'withdrawn', 'started_at' => now()->subMonth(), 'ended_at' => now()->subWeek(), 'created_at' => now(), 'updated_at' => now()]);
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);

    $this->post(route('admin.admission-applications.accept', $application), ['student_id' => $student->id])->assertSessionHasNoErrors();
    expect($student->fresh()->only(['status', 'admission_number', 'class_id', 'roll_number']))->toBe(['status' => 'pending_admission', 'admission_number' => 'OLD-7', 'class_id' => null, 'roll_number' => null]);
    $this->patch(route('admin.students.update', $student), finishForm($student->fresh(), $place))->assertSessionHasNoErrors();
    expect(Student::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($student->fresh()->status)->toBe('active')
        ->and(DB::table('student_enrollments')->where('student_id', $student->id)->get(['status', 'ended_at'])->map(fn ($row) => (array) $row)->all())->toBe([['status' => 'active', 'ended_at' => null]])
        ->and($application->fresh()->status)->toBe('enrolled');
});

test('two people accepting at the same moment make one student', function () {
    $application = application($this->madrasa);
    $other = member($this->madrasa, Tenant::ROLE_ADMIN);
    // Both opened the page before either pressed the button, so both hold the old application.
    [$one, $two] = PublicTenant::run($this->madrasa, function () use ($application, $other): array {
        $conversion = app(AdmissionConversion::class);
        [$mine, $theirs] = [AdmissionApplication::query()->findOrFail($application->id), AdmissionApplication::query()->findOrFail($application->id)];

        return [$conversion->accept($mine, $this->owner), $conversion->accept($theirs, $other)];
    });
    expect($one->id)->toBe($two->id)->and(Student::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(DB::table('student_guardians')->count())->toBe(1)
        ->and($application->fresh()->approved_by_id)->toBe($this->owner->id)
        ->and(DB::table('admission_audit_logs')->where('action', 'approved')->count())->toBe(1);
});

test('files and records are both undone when accepting fails halfway', function () {
    $application = application($this->madrasa, ['documents' => [documentType($this->madrasa, 'STUDENT_PHOTO') => UploadedFile::fake()->image('a.jpg')]]);
    DB::table('admission_applications')->where('id', $application->id)->update(['gender' => null]);
    $before = Storage::disk('private')->allFiles();
    expect(fn () => PublicTenant::run($this->madrasa, fn () => app(AdmissionConversion::class)->accept($application, $this->owner)))->toThrow(ValidationException::class);
    expect(Student::query()->withoutGlobalScopes()->count())->toBe(0)->and(Storage::disk('private')->allFiles())->toBe($before);
});

test('finishing the admission can also open the parent’s login', function () {
    $place = admissionClass($this->madrasa);
    $application = application($this->madrasa, ['father_email' => 'karim@example.test']);
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.accept', $application));
    $student = Student::query()->withoutGlobalScopes()->sole();
    $this->patch(route('admin.students.update', $student), finishForm($student, $place, ['guardian_email' => 'karim@example.test', 'create_parent_account' => '1']))
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.admission-applications.show', $application));

    $parent = User::query()->where('email', 'karim@example.test')->sole();
    expect($parent->is_parent_account)->toBeTrue()
        ->and(StudentGuardian::query()->withoutGlobalScopes()->where('is_primary', true)->sole()->user_id)->toBe($parent->id)
        ->and($application->fresh()->status)->toBe('enrolled')->and($application->fresh()->confirmed_at)->not->toBeNull();
});
