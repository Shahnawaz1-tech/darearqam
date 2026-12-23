<?php

use App\Actions\Students\GenerateAdmissionNumber;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocument;
use App\Models\AdmissionDocumentType;
use App\Models\Branch;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Services\AdmissionCatalogDefaults;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['madrasa.public_tenant_id' => null]);
    Storage::fake('private');
    [$this->north, $this->south] = array_map(function (string $name): Tenant {
        $tenant = Tenant::create(['name' => $name]);
        $tenant->forceFill(['website_enabled' => true, 'admissions_open' => true])->save();
        app(AdmissionCatalogDefaults::class)->seed($tenant);

        return $tenant;
    }, ['North Madrasa', 'South Madrasa']);
    $this->owner = member($this->north, Tenant::ROLE_OWNER);
});

function branchOf(Tenant $tenant, string $name): Branch
{
    return owned($tenant, Branch::class, ['name' => $name, 'is_active' => true]);
}

/** @return array<string, mixed> */
function familyForm(Tenant $tenant, array $change = []): array
{
    return [
        'student_name' => 'Ali Khan', 'father_name' => 'Karim Khan', 'date_of_birth' => '2015-04-02', 'gender' => 'male',
        'department_id' => PublicTenant::run($tenant, fn () => AdmissionDepartment::query()->where('code', 'HIFZ')->value('id')),
        'father_mobile' => '+92 300-1234567', 'current_address' => 'Street 1, Lahore', 'hifz_status' => 'in_progress', 'current_para' => 3,
        ...$change,
    ];
}

function documentType(Tenant $tenant, string $code): int
{
    return (int) PublicTenant::run($tenant, fn () => AdmissionDocumentType::query()->where('code', $code)->value('id'));
}

function application(Tenant $tenant, array $change = []): AdmissionApplication
{
    test()->post("/m/{$tenant->slug}/apply", familyForm($tenant, $change))->assertSessionHasNoErrors();
    test()->flushSession();

    return AdmissionApplication::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

test('a family applies in Urdu, keeps a number, and sees where the application stands', function () {
    $this->get('/m/north-madrasa/apply')->assertOk()->assertInertia(fn (Assert $page) => $page->component('madrasa/apply')
        ->where('open', true)->where('departments.0.name', 'حفظ القرآن')->where('branches', [])->has('documents', 5));

    $photo = documentType($this->north, 'STUDENT_PHOTO');
    $this->post('/m/north-madrasa/apply', familyForm($this->north, ['documents' => [$photo => UploadedFile::fake()->image('ali.jpg')]]))
        ->assertSessionHasNoErrors()->assertRedirect('/m/north-madrasa/apply/status');

    $application = AdmissionApplication::query()->withoutGlobalScopes()->sole();
    expect($application->tenant_id)->toBe($this->north->id)
        ->and($application->status)->toBe('pending')
        ->and($application->father_mobile)->toBe('03001234567')
        ->and($application->admission_number)->toMatch('/^A\d\d-[2-9A-HJ-NP-Z]{6}$/');
    $document = AdmissionDocument::query()->withoutGlobalScopes()->sole();
    expect($document->path)->toStartWith("tenants/{$this->north->id}/admissions/{$application->id}/");
    Storage::disk('private')->assertExists($document->path);

    $this->get('/m/north-madrasa/apply/status')->assertInertia(fn (Assert $page) => $page->where('sent', true)->where('application.number', $application->admission_number)->missing('application.phone'));

    // The number alone, or in another madrasa, shows nothing.
    $this->flushSession();
    $this->get('/m/north-madrasa/apply/status')->assertInertia(fn (Assert $page) => $page->where('application', null));
    $this->post('/m/north-madrasa/apply/status', ['number' => $application->admission_number, 'phone' => '03009999999'])->assertSessionHasErrors('number');
    // Copied by hand, typed on an Urdu keyboard.
    $byHand = strtolower(str_replace('-', ' ', $application->admission_number));
    $this->post('/m/north-madrasa/apply/status', ['number' => $byHand, 'phone' => '۰۳۰۰ ۱۲۳۴۵۶۷'])->assertSessionHasNoErrors();
    $this->post('/m/north-madrasa/apply/status', ['number' => '---', 'phone' => '03001234567'])->assertSessionHasErrors('number');
    $this->post('/m/south-madrasa/apply/status', ['number' => $application->admission_number, 'phone' => '03001234567'])->assertSessionHasErrors('number');
    $this->post('/m/north-madrasa/apply/status', ['number' => mb_strtolower($application->admission_number), 'phone' => '0300 1234567'])->assertSessionHasNoErrors();
    $this->get('/m/north-madrasa/apply/status')->assertInertia(fn (Assert $page) => $page->where('sent', false)->where('application.student', 'Ali Khan'));
    $this->get('/m/south-madrasa/apply/status')->assertInertia(fn (Assert $page) => $page->where('application', null));
    $this->delete('/m/north-madrasa/apply/status');
    $this->get('/m/north-madrasa/apply/status')->assertInertia(fn (Assert $page) => $page->where('application', null));
});

test('guessing a phone number for an application stops after ten tries, however the number is written', function () {
    $application = application($this->north);
    $guess = fn (int $i) => $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post('/m/north-madrasa/apply/status', [
        'number' => str_replace('-', str_repeat(' ', $i), $application->admission_number), 'phone' => '0300999999'.($i % 10),
    ]);

    foreach (range(1, 10) as $i) {
        $guess($i)->assertSessionHasErrors('number');
    }
    $guess(11)->assertTooManyRequests();
});

test('wrong details, foreign choices, bad files and repeats are refused', function () {
    $foreign = PublicTenant::run($this->south, fn () => AdmissionDepartment::query()->value('id'));
    $photo = documentType($this->north, 'STUDENT_PHOTO');
    $send = fn (array $change) => $this->post('/m/north-madrasa/apply', familyForm($this->north, $change));

    $send(['department_id' => $foreign])->assertSessionHasErrors('department_id');
    $send(['father_mobile' => '12345'])->assertSessionHasErrors('father_mobile');
    $send(['date_of_birth' => now()->addDay()->toDateString()])->assertSessionHasErrors('date_of_birth');
    $send(['branch_id' => branchOf($this->south, 'Foreign')->id])->assertSessionHasErrors('branch_id');
    // A real upload, because Laravel's fake one reports the type of its name.
    $script = tempnam(sys_get_temp_dir(), 'apply');
    file_put_contents($script, '<?php echo 1;');
    $send(['documents' => [$photo => new UploadedFile($script, 'photo.jpg', 'image/jpeg', null, true)]])->assertSessionHasErrors("documents.{$photo}");
    unlink($script);
    $send(['website' => 'http://spam.test'])->assertRedirect();
    expect(AdmissionApplication::query()->withoutGlobalScopes()->count())->toBe(0);

    $send([])->assertSessionHasNoErrors();
    $send(['father_mobile' => '0300-1234567'])->assertSessionHasErrors('student_name');
    $send(['student_name' => 'Umar Khan'])->assertSessionHasNoErrors();
    expect(AdmissionApplication::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(Storage::disk('private')->allFiles())->toBe([]);
});

test('nobody can apply while admission, the website or the plan is closed', function () {
    $closed = function (): void {
        $this->get('/m/north-madrasa/apply')->assertInertia(fn (Assert $page) => $page->where('open', false)->where('departments', []));
        $this->post('/m/north-madrasa/apply', familyForm($this->north))->assertSessionHasErrors('student_name');
    };
    $this->north->forceFill(['admissions_open' => false])->save();
    $closed();
    $this->north->forceFill(['admissions_open' => true, 'access_ends_on' => now()->subYear()])->save();
    $closed();
    $this->north->forceFill(['access_ends_on' => null, 'website_enabled' => false])->save();
    $this->post('/m/north-madrasa/apply', familyForm($this->north))->assertNotFound();
    expect(AdmissionApplication::query()->withoutGlobalScopes()->count())->toBe(0);

    $url = route('admin.admission-applications.online');
    $this->actingAs(member($this->north, Tenant::ROLE_BRANCH_ADMIN, branchOf($this->north, 'City')))->put($url, ['open' => false])->assertForbidden();
    $this->flushSession();
    $this->actingAs($this->owner)->put($url, ['open' => false])->assertSessionHasNoErrors();
    expect($this->north->fresh()->admissions_open)->toBeFalse()->and($this->south->fresh()->admissions_open)->toBeTrue();
});

test('the office asks, corrects, refuses and reopens, and the family reads the message', function () {
    $application = application($this->north);
    $this->actingAs($this->owner);
    $status = route('admin.admission-applications.status', $application);

    $this->patch($status, ['status' => 'correction_requested'])->assertSessionHasErrors('message');
    $this->patch($status, ['status' => 'approved'])->assertSessionHasErrors('status');
    $this->patch($status, ['status' => 'correction_requested', 'message' => 'Please bring the B-form.'])->assertSessionHasNoErrors();
    $this->patch(route('admin.admission-applications.update', $application), familyForm($this->north, ['student_name' => 'Ali Raza']))->assertSessionHasNoErrors();
    expect($application->fresh()->only(['status', 'student_name', 'family_message']))
        ->toBe(['status' => 'correction_requested', 'student_name' => 'Ali Raza', 'family_message' => 'Please bring the B-form.']);

    $this->patch($status, ['status' => 'rejected', 'message' => 'No places left.'])->assertSessionHasNoErrors();
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasErrors('status');
    $this->patch($status, ['status' => 'under_review'])->assertSessionHasNoErrors();

    $this->get(route('admin.admission-applications.show', $application))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('application.status', 'under_review')->where('application.message', null)
        ->has('application.history', 5)->where('application.history.4.by', null)->where('application.history.0.by', $this->owner->name));
    $this->get(route('admin.admission-applications.print', $application))->assertOk()->assertSee('Ali Raza')->assertSee('North Madrasa');
    $this->get(route('admin.admission-applications.index', ['search' => '0300 1234567']))->assertInertia(fn (Assert $page) => $page->has('applications.data', 1)->where('counts.under_review', 1));
    $this->get(route('admin.admission-applications.index', ['search' => 'nobody']))->assertInertia(fn (Assert $page) => $page->has('applications.data', 0));
});

test('accepting makes one waiting student with guardian and papers, and the admission form finishes it', function () {
    $files = [
        documentType($this->north, 'STUDENT_PHOTO') => UploadedFile::fake()->image('ali.jpg'),
        documentType($this->north, 'B_FORM_COPY') => UploadedFile::fake()->create('bform.pdf', 20, 'application/pdf'),
    ];
    $session = DB::table('academic_sessions')->insertGetId(['tenant_id' => $this->north->id, 'name' => '2026-27', 'code' => '2026', 'is_active' => true, 'is_current' => true, 'starts_at' => '2026-04-01', 'ends_at' => '2027-03-31', 'created_at' => now(), 'updated_at' => now()]);
    $class = DB::table('classes')->insertGetId(['tenant_id' => $this->north->id, 'name' => 'Hifz A', 'session' => '2026-27', 'academic_session_id' => $session, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $application = application($this->north, ['documents' => $files]);
    $this->actingAs($this->owner);
    $accept = route('admin.admission-applications.accept', $application);

    $response = $this->post($accept)->assertSessionHasNoErrors();
    $student = Student::query()->withoutGlobalScopes()->sole();
    $response->assertRedirect(route('admin.admission.create', ['student_id' => $student->id]));
    $this->post($accept)->assertRedirect(route('admin.admission.create', ['student_id' => $student->id]));

    expect(Student::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($student->only(['tenant_id', 'name', 'status', 'phone', 'academic_session_id']))->toBe(['tenant_id' => $this->north->id, 'name' => 'Ali Khan', 'status' => 'pending_admission', 'phone' => '03001234567', 'academic_session_id' => $session])
        ->and($application->fresh()->status)->toBe('approved')
        ->and($application->fresh()->student_id)->toBe($student->id);
    $guardian = StudentGuardian::query()->withoutGlobalScopes()->sole();
    expect($guardian->only(['tenant_id', 'student_id', 'name', 'relationship', 'is_primary']))->toBe(['tenant_id' => $this->north->id, 'student_id' => $student->id, 'name' => 'Karim Khan', 'relationship' => 'Father', 'is_primary' => true]);
    $paper = StudentDocument::query()->withoutGlobalScopes()->sole();
    expect($paper->type)->toBe('b_form')->and(Storage::disk('private')->allFiles())->toHaveCount(4);
    $this->get(route('student-files.students.photo', $student))->assertOk();
    $this->get(route('admin.students.documents.download', [$student, $paper]))->assertOk();

    // The page keeps the child's name and the student made from it apart.
    $this->get(route('admin.admission-applications.show', $application))->assertInertia(fn (Assert $page) => $page
        ->where('application.student', 'Ali Khan')->where('application.record', ['id' => $student->id, 'waiting' => true, 'archived' => false]));

    // An accepted application is closed; from here on the student's record is changed.
    $this->patch(route('admin.admission-applications.update', $application), familyForm($this->north))->assertSessionHasErrors('status');
    $this->patch(route('admin.admission-applications.status', $application), ['status' => 'rejected', 'message' => 'Too late now.'])->assertSessionHasErrors('status');

    $this->patch(route('admin.students.update', $student), [
        'admission_mode' => 1, 'name' => 'Ali Khan', 'father_name' => 'Karim Khan', 'guardian_name' => 'Karim Khan', 'guardian_phone' => '03001234567',
        'emergency_contact' => '03001234567', 'class_id' => $class, 'phone' => '03001234567', 'gender' => 'male', 'date_of_birth' => '2015-04-02',
        'address' => 'Street 1, Lahore', 'admission_date' => now()->toDateString(), 'academic_session_id' => $session,
        'email' => 'ali-khan@example.test', 'create_student_account' => '1',
        'parent_declaration_accepted' => '1', 'status' => 'pending_admission',
    ])->assertSessionHasNoErrors();
    $student->refresh();
    expect($student->status)->toBe('active')->and($student->class_id)->toBe($class)->and($student->admission_number)->not->toBeNull()
        ->and(DB::table('student_enrollments')->where('student_id', $student->id)->where('status', 'active')->count())->toBe(1)
        ->and($student->user->email)->toBe('ali-khan@example.test');
    expect($this->north->users()->whereKey($student->user_id)->firstOrFail()->pivot->role)
        ->toBe(Tenant::ROLE_STUDENT);
});

test('another madrasa, another branch and other roles never reach an application', function () {
    [$city, $village] = [branchOf($this->north, 'City'), branchOf($this->north, 'Village')];
    $this->get('/m/north-madrasa/apply')->assertInertia(fn (Assert $page) => $page->has('branches', 2));
    $this->post('/m/north-madrasa/apply', familyForm($this->north))->assertSessionHasErrors('branch_id');
    $photo = documentType($this->north, 'STUDENT_PHOTO');
    $application = application($this->north, ['branch_id' => $city->id, 'documents' => [$photo => UploadedFile::fake()->image('a.jpg')]]);
    $document = AdmissionDocument::query()->withoutGlobalScopes()->sole();
    $foreign = application($this->south);
    $routes = fn (AdmissionApplication $application): array => [
        ['get', route('admin.admission-applications.show', $application)],
        ['get', route('admin.admission-applications.print', $application)],
        ['get', route('admin.admission-applications.document', [$application, $document])],
        ['post', route('admin.admission-applications.accept', $application)],
        ['patch', route('admin.admission-applications.status', $application)],
        ['patch', route('admin.admission-applications.update', $application)],
    ];

    foreach ([[Tenant::ROLE_BRANCH_ADMIN, $village], [Tenant::ROLE_BRANCH_ADMIN, null], [Tenant::ROLE_ACCOUNTANT, null], [Tenant::ROLE_STAFF, $city], [Tenant::ROLE_PARENT, null]] as [$role, $branch]) {
        $this->flushSession();
        $this->actingAs(member($this->north, $role, $branch));
        foreach ($routes($application) as [$method, $url]) {
            expect($this->{$method}($url)->status())->toBe(403, "{$role} {$method} {$url}");
        }
    }

    $this->flushSession();
    $this->actingAs($this->owner);
    foreach ($routes($foreign) as [$method, $url]) {
        expect($this->{$method}($url)->status())->toBe(404, "{$method} {$url}");
    }
    $this->get(route('admin.admission-applications.document', [$application, $document]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('admin.admission-applications.index'))->assertInertia(fn (Assert $page) => $page->has('applications.data', 1)->where('applications.data.0.id', $application->id));

    // The branch's own admin works with it, but cannot move it to another branch.
    $this->flushSession();
    $this->actingAs(member($this->north, Tenant::ROLE_BRANCH_ADMIN, $city));
    $this->patch(route('admin.admission-applications.update', $application), familyForm($this->north, ['branch_id' => $village->id, 'student_name' => 'New Name']))->assertSessionHasNoErrors();
    expect($application->fresh()->only(['branch_id', 'student_name']))->toBe(['branch_id' => $city->id, 'student_name' => 'New Name']);
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();
    expect(Student::query()->withoutGlobalScopes()->sole()->branch_id)->toBe($city->id);
});

test('a madrasa whose plan has ended reads applications but changes nothing', function () {
    $application = application($this->north);
    $this->north->forceFill(['access_ends_on' => now()->subYear()])->save();
    $this->actingAs($this->owner)->get(route('admin.admission-applications.show', $application))->assertOk();
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasErrors('madrasa');
    expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('admission numbers never carry another madrasa initials', function () {
    config(['madrasa.public_tenant_id' => $this->north->id]);
    $number = fn (Tenant $tenant) => PublicTenant::run($tenant, fn () => app(GenerateAdmissionNumber::class)->handle($tenant, '2026-27'));

    expect($number($this->north))->toBe("DEA-{$this->north->id}-2026-0001")
        ->and($number($this->south))->toBe("ADM-{$this->south->id}-2026-0001");

    // A madrasa that already uses DEA numbers goes on with them.
    owned($this->south, Student::class, ['name' => 'Old Student', 'admission_number' => "DEA-{$this->south->id}-2025-0001"]);
    expect($number($this->south))->toBe("DEA-{$this->south->id}-2026-0002");
});
