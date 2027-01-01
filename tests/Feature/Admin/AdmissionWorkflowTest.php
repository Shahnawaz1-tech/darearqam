<?php

use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionAssessmentTemplate;
use App\Models\AdmissionDocument;
use App\Models\AdmissionInterview;
use App\Models\Student;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** Papers, tests, interviews and the decision. */
beforeEach(function () {
    config(['madrasa.public_tenant_id' => null]);
    Storage::fake('private');
    $this->madrasa = admissionMadrasa('North Madrasa');
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
});

function testTemplate(Tenant $madrasa, array $change = []): AdmissionAssessmentTemplate
{
    return owned($madrasa, AdmissionAssessmentTemplate::class, [
        'name' => 'Quran reading', 'category' => 'quran_reading', 'total_marks' => 50, 'passing_marks' => 25, 'is_active' => true, 'sort_order' => 0, ...$change,
    ]);
}

function theFile(AdmissionApplication $application): AdmissionDocument
{
    return AdmissionDocument::query()->withoutGlobalScopes()->where('admission_application_id', $application->id)->latest('id')->firstOrFail();
}

test('the next scheduled appointment determines the application stage', function () {
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);
    app(\App\Tenancy\TenantContext::class)->initialize(new \Illuminate\Database\Eloquent\Collection([$this->madrasa]), $this->madrasa);
    $workflow = app(\App\Services\Admissions\AdmissionWorkflow::class);
    owned($this->madrasa, AdmissionAssessment::class, [
        'admission_application_id' => $application->id, 'name' => 'Reading', 'category' => 'quran_reading',
        'total_marks' => 50, 'passing_marks' => 25, 'scheduled_on' => '2030-01-01', 'scheduled_time' => '09:00',
    ]);
    owned($this->madrasa, AdmissionInterview::class, [
        'admission_application_id' => $application->id, 'scheduled_on' => '2030-01-01', 'scheduled_time' => '11:00',
    ]);
    $workflow->settle($application);
    expect($application->fresh()->status)->toBe('assessment_scheduled');
});

test('a paper is checked, refused with a reason, replaced by the family and verified', function () {
    $photo = documentType($this->madrasa, 'STUDENT_PHOTO');
    $application = application($this->madrasa, ['documents' => [$photo => UploadedFile::fake()->image('my child.jpg')]]);
    $first = theFile($application);
    expect($first->status)->toBe('submitted')->and($first->path)->not->toContain('child')->and(Storage::disk('private')->exists($first->path))->toBeTrue();
    openAs($this->owner, $this->madrasa);
    $check = fn (AdmissionDocument $file): string => route('admin.admission-applications.documents.update', [$application, $file]);

    $this->patch($check($first), ['status' => 'under_verification'])->assertSessionHasNoErrors();
    $this->patch($check($first), ['status' => 'replacement_requested'])->assertSessionHasErrors('remarks');
    $this->patch($check($first), ['status' => 'submitted'])->assertSessionHasErrors('status');
    $this->patch($check($first), ['status' => 'replacement_requested', 'remarks' => 'The face is not clear.'])->assertSessionHasNoErrors();
    expect($application->fresh()->status)->toBe('documents_incomplete')->and($first->fresh()->only(['status', 'remarks', 'checked_by_id']))->toBe(['status' => 'replacement_requested', 'remarks' => 'The face is not clear.', 'checked_by_id' => $this->owner->id]);

    // The family sees the reason and sends another one.
    $this->flushSession();
    auth()->logout();
    $this->post('/m/north-madrasa/apply/status', ['number' => $application->admission_number, 'phone' => '0300 1234567'])->assertSessionHasNoErrors();
    $this->get('/m/north-madrasa/apply/status')->assertInertia(fn (Assert $page) => $page
        ->where('application.papers', fn ($papers) => collect($papers)->firstWhere('input', "documents.{$photo}")['remarks'] === 'The face is not clear.'));
    $this->post('/m/north-madrasa/apply/status/reply', ['documents' => [$photo => UploadedFile::fake()->image('better.jpg')]])->assertSessionHasNoErrors();
    $second = theFile($application);
    expect($second->id)->not->toBe($first->id)->and($second->status)->toBe('submitted')->and($first->fresh()->superseded_at)->not->toBeNull()
        ->and(Storage::disk('private')->exists($first->path))->toBeTrue()->and($application->fresh()->status)->toBe('under_review');

    openAs($this->owner, $this->madrasa);
    $this->patch($check($first), ['status' => 'verified'])->assertSessionHasErrors('status');
    $this->patch($check($second), ['status' => 'verified'])->assertSessionHasNoErrors();
    $this->get(route('admin.admission-applications.show', $application))->assertInertia(fn (Assert $page) => $page
        ->where('application.documents', function ($documents) use ($photo): bool {
            $row = collect($documents)->firstWhere('type_id', $photo);

            return $row['status'] === 'verified' && $row['current']['checked_by'] === $this->owner->name && count($row['older']) === 1;
        }));
    $this->get(route('admin.admission-applications.document', [$application, $second, 'download' => 1]))->assertOk()->assertDownload();
});

test('files are judged by content and size, and reach only the right people', function () {
    [$city, $village] = [branchOf($this->madrasa, 'City'), branchOf($this->madrasa, 'Village')];
    $type = documentType($this->madrasa, 'B_FORM_COPY');
    $send = fn ($file) => $this->post('/m/north-madrasa/apply', familyForm($this->madrasa, ['branch_id' => $city->id, 'documents' => [$type => $file]]));
    $send(realUpload('bform.pdf', '<html><script>alert(1)</script></html>'))->assertSessionHasErrors("documents.{$type}");
    $send(UploadedFile::fake()->create('bform.pdf', 9000, 'application/pdf'))->assertSessionHasErrors("documents.{$type}");
    $send(realUpload('bform.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"))->assertSessionHasNoErrors();
    $application = AdmissionApplication::query()->withoutGlobalScopes()->sole();
    $file = theFile($application);
    $url = route('admin.admission-applications.document', [$application, $file]);
    $upload = route('admin.admission-applications.documents.store', $application);

    auth()->logout();
    $this->flushSession();
    $this->get($url)->assertRedirect(route('login'));
    foreach ([[Tenant::ROLE_BRANCH_ADMIN, $village], [Tenant::ROLE_STAFF, $city], [Tenant::ROLE_PARENT, null], [Tenant::ROLE_ACCOUNTANT, null]] as [$role, $branch]) {
        openAs(member($this->madrasa, $role, $branch), $this->madrasa)->get($url)->assertForbidden();
        $this->post($upload, ['documents' => [$type => UploadedFile::fake()->image('x.jpg')]])->assertForbidden();
        $this->patch(route('admin.admission-applications.documents.update', [$application, $file]), ['status' => 'verified'])->assertForbidden();
    }
    $south = admissionMadrasa('South Madrasa');
    openAs(member($south, Tenant::ROLE_OWNER), $south)->get($url)->assertNotFound();

    // A file of one application is not opened through another.
    openAs($this->owner, $this->madrasa);
    $other = application($this->madrasa, ['branch_id' => $city->id, 'student_name' => 'Other Child']);
    openAs($this->owner, $this->madrasa)->get(route('admin.admission-applications.document', [$other, $file]))->assertNotFound();
    expect($file->fresh()->status)->toBe('submitted');
});

test('a test is planned, moved, and passed or failed by its marks', function () {
    $application = application($this->madrasa);
    $teacher = member($this->madrasa, Tenant::ROLE_STAFF);
    $stranger = member($this->madrasa, Tenant::ROLE_PARENT);
    $template = testTemplate($this->madrasa, ['instructions' => 'Let the child read five lines.']);
    $foreign = testTemplate(admissionMadrasa('South Madrasa'));
    openAs($this->owner, $this->madrasa);
    $day = now('Asia/Karachi')->addDays(3)->toDateString();
    $store = route('admin.admission-applications.meetings.store', [$application, 'assessments']);

    $this->post($store, ['template_id' => $foreign->id, 'scheduled_on' => $day])->assertSessionHasErrors('template_id');
    $this->post($store, ['template_id' => $template->id, 'scheduled_on' => '2020-01-01', 'scheduled_time' => '9 am'])->assertSessionHasErrors(['scheduled_on', 'scheduled_time']);
    $this->post($store, ['template_id' => $template->id, 'scheduled_on' => $day, 'examiner_id' => $stranger->id])->assertSessionHasErrors('examiner_id');
    $this->post($store, ['template_id' => $template->id, 'scheduled_on' => $day, 'scheduled_time' => '09:30', 'place' => 'Hall 1', 'examiner_id' => $teacher->id])->assertSessionHasNoErrors();
    $this->post($store, ['template_id' => $template->id, 'scheduled_on' => $day])->assertSessionHasErrors('template_id');
    $test = AdmissionAssessment::query()->withoutGlobalScopes()->sole();
    expect($application->fresh()->status)->toBe('assessment_scheduled')->and($test->only(['total_marks', 'passing_marks', 'evaluator_name']))->toBe(['total_marks' => 50, 'passing_marks' => 25, 'evaluator_name' => $teacher->name]);

    $this->put(route('admin.admission-applications.meetings.update', [$application, 'assessments', $test->id]), ['scheduled_on' => $day, 'scheduled_time' => '11:00', 'examiner_id' => $teacher->id])->assertSessionHasNoErrors();
    $record = route('admission-meetings.record', ['assessments', $test->id]);
    // Not accepted while its result is still open.
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasErrors('status');

    // The teacher sees this child and nothing more of the application.
    openAs($teacher, $this->madrasa)->get(route('admission-meetings.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('meetings', 1)->where('meetings.0.student', 'Ali Khan')->where('meetings.0.time', '11:00')->where('meetings.0.instructions', 'Let the child read five lines.')->missing('meetings.0.phone')->missing('meetings.0.sections'));
    $this->get(route('admin.admission-applications.show', $application))->assertForbidden();
    $this->patch($record, ['marks' => 51])->assertSessionHasErrors('marks');
    $this->patch($record, ['marks' => -1])->assertSessionHasErrors('marks');
    $this->patch($record, ['marks' => 24.5, 'remarks' => 'Weak tajweed', 'passed' => 1])->assertSessionHasNoErrors();
    expect($test->fresh()->only(['status', 'passed', 'remarks', 'recorded_by_id']))->toBe(['status' => 'completed', 'passed' => false, 'remarks' => 'Weak tajweed', 'recorded_by_id' => $teacher->id])
        ->and($application->fresh()->status)->toBe('assessment_completed');
    $this->patch($record, ['marks' => 25])->assertSessionHasNoErrors();
    expect($test->fresh()->passed)->toBeTrue();

    openAs(member($this->madrasa, Tenant::ROLE_STAFF), $this->madrasa)->patch($record, ['marks' => 50])->assertForbidden();
    openAs($stranger, $this->madrasa)->patch($record, ['marks' => 50])->assertForbidden();
    expect((float) $test->fresh()->marks)->toBe(25.0);
});

test('a test with parts adds up its marks', function () {
    $application = application($this->madrasa);
    $template = testTemplate($this->madrasa, ['total_marks' => 30, 'passing_marks' => 15, 'criteria' => [['name' => 'Fluency', 'marks' => 10], ['name' => 'Memory', 'marks' => 20]]]);
    openAs($this->owner, $this->madrasa);
    $this->post(route('admin.admission-applications.meetings.store', [$application, 'assessments']), ['template_id' => $template->id, 'scheduled_on' => now('Asia/Karachi')->toDateString()])->assertSessionHasNoErrors();
    $test = AdmissionAssessment::query()->withoutGlobalScopes()->sole();
    $record = route('admission-meetings.record', ['assessments', $test->id]);
    $this->patch($record, ['marks' => 30])->assertSessionHasErrors('scores');
    $this->patch($record, ['scores' => [10]])->assertSessionHasErrors('scores');
    $this->patch($record, ['scores' => [11, 5]])->assertSessionHasErrors('scores.0');
    $this->patch($record, ['scores' => [8, 9.5]])->assertSessionHasNoErrors();
    expect((float) $test->fresh()->marks)->toBe(17.5)->and($test->fresh()->passed)->toBeTrue();
});

test('an interview is planned, held with a recommendation, and a missed one frees the application', function () {
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);
    $store = route('admin.admission-applications.meetings.store', [$application, 'interviews']);
    $day = now('Asia/Karachi')->toDateString();
    $this->post($store, ['scheduled_on' => $day])->assertSessionHasNoErrors();
    $this->post($store, ['scheduled_on' => $day])->assertSessionHasErrors('scheduled_on');
    $missed = AdmissionInterview::query()->withoutGlobalScopes()->sole();
    $this->delete(route('admin.admission-applications.meetings.cancel', [$application, 'interviews', $missed->id]), ['missed' => 1])->assertSessionHasNoErrors();
    expect($missed->fresh()->status)->toBe('missed')->and($application->fresh()->status)->toBe('under_review');

    $this->post($store, ['scheduled_on' => $day, 'examiner_id' => $this->owner->id])->assertSessionHasNoErrors();
    $interview = AdmissionInterview::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $record = route('admission-meetings.record', ['interviews', $interview->id]);
    $this->patch($record, ['student_attended' => 1, 'parent_attended' => 1, 'recommendation' => 'maybe'])->assertSessionHasErrors('recommendation');
    $this->patch($record, ['student_attended' => 1, 'parent_attended' => 0, 'recommendation' => 'admit_with_condition', 'remarks' => 'Needs help in reading'])->assertSessionHasNoErrors();
    expect($interview->fresh()->only(['status', 'student_attended', 'parent_attended', 'recommendation']))->toBe(['status' => 'completed', 'student_attended' => true, 'parent_attended' => false, 'recommendation' => 'admit_with_condition'])
        ->and($application->fresh()->status)->toBe('interview_completed');
    // A test of one application is not changed through another's address.
    $other = application($this->madrasa, ['student_name' => 'Other Child']);
    openAs($this->owner, $this->madrasa)->put(route('admin.admission-applications.meetings.update', [$other, 'interviews', $interview->id]), ['scheduled_on' => $day])->assertNotFound();
});

test('the steps a madrasa requires hold back acceptance until they are done', function () {
    admissionOptions($this->madrasa, 'steps', ['documents_required' => true, 'assessment_required' => true, 'interview_required' => true]);
    DB::table('admission_document_types')->where('tenant_id', $this->madrasa->id)->where('code', '!=', 'B_FORM_COPY')->update(['is_required' => false]);
    $type = documentType($this->madrasa, 'B_FORM_COPY');
    DB::table('admission_document_types')->where('id', $type)->update(['is_required' => true]);
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);
    $accept = route('admin.admission-applications.accept', $application);
    $missing = fn (array $expected) => $this->get(route('admin.admission-applications.show', $application))->assertInertia(fn (Assert $page) => $page->where('steps.missing', $expected));
    $day = now('Asia/Karachi')->toDateString();

    $missing(['assessment', 'interview', 'documents']);
    $this->post($accept)->assertSessionHasErrors('status');
    $this->post(route('admin.admission-applications.documents.store', $application), ['documents' => [$type => UploadedFile::fake()->create('b.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
    $missing(['assessment', 'interview', 'documents']);
    $this->patch(route('admin.admission-applications.documents.update', [$application, theFile($application)]), ['status' => 'verified'])->assertSessionHasNoErrors();
    $missing(['assessment', 'interview']);
    $this->post(route('admin.admission-applications.meetings.store', [$application, 'assessments']), ['template_id' => testTemplate($this->madrasa)->id, 'scheduled_on' => $day])->assertSessionHasNoErrors();
    $missing(['assessment_open', 'interview']);
    $this->patch(route('admission-meetings.record', ['assessments', AdmissionAssessment::query()->withoutGlobalScopes()->sole()->id]), ['marks' => 40])->assertSessionHasNoErrors();
    $this->post($accept)->assertSessionHasErrors('status');
    $this->post(route('admin.admission-applications.meetings.store', [$application, 'interviews']), ['scheduled_on' => $day])->assertSessionHasNoErrors();
    $this->patch(route('admission-meetings.record', ['interviews', AdmissionInterview::query()->withoutGlobalScopes()->sole()->id]), ['student_attended' => 1, 'parent_attended' => 1, 'recommendation' => 'admit'])->assertSessionHasNoErrors();
    $missing([]);
    expect(Student::query()->withoutGlobalScopes()->count())->toBe(0);
    $this->post($accept)->assertSessionHasNoErrors();
    expect($application->fresh()->status)->toBe('approved');
});

test('no step is taken out of turn', function () {
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);
    $status = route('admin.admission-applications.status', $application);
    foreach (['approved', 'enrolled', 'assessment_scheduled', 'interview_completed', 'draft', 'pending', 'anything'] as $to) {
        $this->patch($status, ['status' => $to, 'message' => 'A clear message.'])->assertSessionHasErrors('status');
    }
    $this->post(route('admin.admission-applications.confirm', $application))->assertSessionHasErrors('status');
    expect($application->fresh()->status)->toBe('pending');

    $this->post(route('admin.admission-applications.meetings.store', [$application, 'interviews']), ['scheduled_on' => now('Asia/Karachi')->toDateString()])->assertSessionHasNoErrors();
    $interview = AdmissionInterview::query()->withoutGlobalScopes()->sole();
    $this->patch($status, ['status' => 'rejected'])->assertSessionHasErrors('message');
    $this->patch($status, ['status' => 'rejected', 'message' => 'No places are left.'])->assertSessionHasNoErrors();
    // Refusing ends what was planned, and nothing more is recorded.
    expect($interview->fresh()->status)->toBe('cancelled');
    $this->patch(route('admission-meetings.record', ['interviews', $interview->id]), ['student_attended' => 1, 'parent_attended' => 1, 'recommendation' => 'admit'])->assertSessionHasErrors('status');
    $this->post(route('admin.admission-applications.meetings.store', [$application, 'interviews']), ['scheduled_on' => now('Asia/Karachi')->toDateString()])->assertSessionHasErrors('status');
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasErrors('status');

    $this->patch($status, ['status' => 'under_review'])->assertSessionHasNoErrors();
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();
    foreach (['under_review', 'rejected', 'correction_requested'] as $to) {
        $this->patch($status, ['status' => $to, 'message' => 'Too late for this.'])->assertSessionHasErrors('status');
    }
    // Each step names who took it, and what it changed.
    $log = DB::table('admission_audit_logs')->where('admission_application_id', $application->id)->orderBy('id')->get(['action', 'actor_id', 'previous_status', 'new_status', 'remarks']);
    expect($log->map(fn ($row) => [$row->action, $row->previous_status, $row->new_status])->all())->toBe([
        ['submitted', null, 'pending'], ['interview_planned', 'pending', 'interview_scheduled'], ['rejected', 'interview_scheduled', 'rejected'],
        ['under_review', 'rejected', 'under_review'], ['approved', 'under_review', 'approved'],
    ])->and($log->skip(1)->pluck('actor_id')->unique()->values()->all())->toBe([$this->owner->id])->and($log[2]->remarks)->toBe('No places are left.');
});
