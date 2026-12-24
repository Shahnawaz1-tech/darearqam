<?php

use App\Jobs\DeliverAdmissionMessage;
use App\Mail\AdmissionUpdate;
use App\Models\AdmissionApplication;
use App\Models\AdmissionMessage;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** What follows a decision: fees, messages, tracking, figures and files. */
beforeEach(function () {
    config(['madrasa.public_tenant_id' => null, 'mail.default' => 'array']);
    Storage::fake('private');
    $this->madrasa = admissionMadrasa('North Madrasa');
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
});

/** Accept an application and give the child a class. */
function enrollChild(AdmissionApplication $application, array $place): Student
{
    test()->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();
    $student = Student::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    test()->patch(route('admin.students.update', $student), finishForm($student, $place))->assertSessionHasNoErrors();

    return $student->fresh();
}

test('the first challan is made once, is not a payment, and holds the confirmation', function () {
    admissionOptions($this->madrasa, 'steps', ['fee_required' => true]);
    $place = admissionClass($this->madrasa);
    $application = application($this->madrasa);
    openAs($this->owner, $this->madrasa);
    $challan = route('admin.admission-applications.challan', $application);
    $confirm = route('admin.admission-applications.confirm', $application);
    $this->post($challan)->assertNotFound();
    $student = enrollChild($application, $place);
    expect($application->fresh()->only(['status', 'confirmed_at']))->toBe(['status' => 'enrolled', 'confirmed_at' => null]);

    // No fee is set up: said so, and nothing is made up.
    $this->post($challan)->assertSessionHasErrors('message');
    $this->post($confirm)->assertSessionHasErrors('status');
    foreach ([['Admission fee', 'once', 2000], ['Monthly fee', 'monthly', 1500]] as [$name, $how, $amount]) {
        owned($this->madrasa, FeeStructure::class, ['name' => $name, 'frequency' => $how, 'amount' => $amount, 'starts_on' => now()->startOfMonth()->toDateString(), 'is_active' => true]);
    }
    $this->post($challan)->assertSessionHasNoErrors();
    $this->post($challan)->assertSessionHasErrors('message');
    $bills = StudentFeeInvoice::query()->withoutGlobalScopes()->where('student_id', $student->id)->get();
    expect($bills)->toHaveCount(1)->and((float) $bills[0]->balance)->toBeGreaterThan(0.0);
    $this->post($confirm)->assertSessionHasErrors('status');

    $this->get(route('admin.admission-applications.show', $application))->assertInertia(fn (Assert $page) => $page
        ->has('fee.bills', 1)->where('fee.settled', false)->where('fee.required', true)->where('steps.confirm', true));
    $this->post(route('admin.fees.students.payments.store', $student), paymentForm((int) $bills[0]->balance))->assertSessionHasNoErrors();
    $this->post($confirm)->assertSessionHasNoErrors();
    expect($application->fresh()->confirmed_at)->not->toBeNull()->and($application->fresh()->confirmed_by_id)->toBe($this->owner->id);
});

test('messages are written down, sent in the family’s language, and never called sent too early', function () {
    admissionOptions($this->madrasa, 'messages', ['channels' => ['email', 'whatsapp', 'sms'], 'events' => ['approved' => ['enabled' => false, 'text' => []], 'rejected' => ['enabled' => true, 'text' => ['ur' => 'معذرت {student}', 'en' => '', 'ar' => '']]]]);
    Mail::fake();
    Http::fake();
    config(['services.whatsapp_cloud.phone_number_id' => null, 'services.twilio.account_sid' => null]);
    $application = application($this->madrasa, ['father_email' => 'karim@example.test']);
    $messages = fn (string $event) => AdmissionMessage::query()->withoutGlobalScopes()->where('event', $event)->orderBy('id')->get();
    expect($messages('submitted')->pluck('status', 'channel')->all())->toBe(['email' => 'sent', 'whatsapp' => 'skipped', 'sms' => 'skipped'])
        ->and($messages('submitted')->pluck('error', 'channel')->all())->toBe(['email' => null, 'whatsapp' => 'not_set_up', 'sms' => 'not_set_up'])
        ->and($messages('submitted')[0]->body)->toContain($application->admission_number)->toContain('Ali Khan');
    Mail::assertSent(AdmissionUpdate::class, fn ($mail) => $mail->hasTo('karim@example.test'));
    Http::assertNothingSent();

    openAs($this->owner, $this->madrasa);
    $this->patch(route('admin.admission-applications.status', $application), ['status' => 'rejected', 'message' => 'No places left.'])->assertSessionHasNoErrors();
    expect($messages('rejected')->first()->body)->toBe('معذرت Ali Khan');
    $this->patch(route('admin.admission-applications.status', $application), ['status' => 'under_review']);
    $this->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();
    expect($messages('approved'))->toHaveCount(0);
});

test('a provider that refuses or is down leaves an honest mark, and the message can go again', function () {
    config(['services.twilio.account_sid' => 'AC1', 'services.twilio.auth_token' => 'secret', 'services.twilio.sms_from' => '+15550001111']);
    admissionOptions($this->madrasa, 'messages', ['channels' => ['sms'], 'events' => []]);
    Http::fake(['*' => Http::sequence()->push(['message' => 'Bad number'], 400)->push('', 503)->push(['sid' => 'SM1', 'status' => 'queued'], 201)]);
    $application = application($this->madrasa);
    $message = AdmissionMessage::query()->withoutGlobalScopes()->sole();
    expect($message->status)->toBe('failed')->and($message->sent_at)->toBeNull()->and($message->error)->not->toContain('secret');

    Queue::fake();
    $south = admissionMadrasa('South Madrasa');
    openAs(member($south, Tenant::ROLE_OWNER), $south)->post(route('admin.admission-applications.messages.resend', [$application, $message]))->assertNotFound();
    openAs($this->owner, $this->madrasa)->post(route('admin.admission-applications.messages.resend', [$application, $message]))->assertSessionHasNoErrors();
    expect($message->fresh()->status)->toBe('queued');
    Queue::assertPushed(DeliverAdmissionMessage::class, 1);
    $job = new DeliverAdmissionMessage($this->madrasa->id, $message->id);
    // Down for the moment: it stays waiting, and the queue tries again.
    expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class)->and($message->fresh()->status)->toBe('queued');
    app()->call([$job, 'handle']);
    expect($message->fresh()->status)->toBe('sent')->and($message->fresh()->sent_at)->not->toBeNull();
    $this->post(route('admin.admission-applications.messages.resend', [$application, $message]))->assertSessionHasErrors('message');
});

test('tracking tells the family enough and nobody else anything', function () {
    $application = application($this->madrasa, ['b_form' => '35202-1234567-1', 'father_email' => 'karim@example.test']);
    openAs($this->owner, $this->madrasa);
    $this->patch(route('admin.admission-applications.update', $application), familyForm($this->madrasa, ['b_form' => '35202-1234567-1', 'special_requirements' => 'SECRET-NOTE']))->assertSessionHasNoErrors();
    $this->patch(route('admin.admission-applications.status', $application), ['status' => 'correction_requested', 'message' => 'Please send the B-form.'])->assertSessionHasNoErrors();
    auth()->logout();
    $this->flushSession();
    $find = fn (array $with) => $this->post('/m/north-madrasa/apply/status', $with);

    // The same answer for a wrong number, a wrong phone and another madrasa's application.
    $wrong = [];
    foreach ([['number' => 'A26-222222', 'phone' => '03001234567'], ['number' => $application->admission_number, 'phone' => '03009999999'], ['number' => (string) $application->id, 'phone' => '03001234567']] as $try) {
        $find($try)->assertSessionHasErrors('number');
        $wrong[] = session('errors')->first('number');
        $this->flushSession();
    }
    admissionMadrasa('South Madrasa');
    $this->post('/m/south-madrasa/apply/status', ['number' => $application->admission_number, 'phone' => '03001234567'])->assertSessionHasErrors('number');
    $wrong[] = session('errors')->first('number');
    expect(array_unique($wrong))->toHaveCount(1);
    $this->flushSession();
    $this->post('/m/north-madrasa/apply/status/reply', ['reply' => 'Let me in'])->assertSessionHasErrors('number');

    $find(['number' => strtolower($application->admission_number), 'phone' => '+92 300 1234567'])->assertSessionHasNoErrors();
    $page = $this->get('/m/north-madrasa/apply/status')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('application.status', 'correction_requested')->where('application.message', 'Please send the B-form.')->where('application.canReply', true)
        ->missing('application.id')->missing('application.history'));
    foreach (['35202', '1234567-1', '03001234567', 'karim@example.test', 'Street 1', 'SECRET-NOTE', $this->owner->name] as $secret) {
        expect(json_encode($page->viewData('page')['props']['application']))->not->toContain($secret);
    }

    $this->post('/m/north-madrasa/apply/status/reply', [])->assertSessionHasErrors('reply');
    $this->post('/m/north-madrasa/apply/status/reply', ['reply' => 'We will bring it on Friday.'])->assertSessionHasNoErrors();
    expect($application->fresh()->status)->toBe('under_review')
        ->and($application->auditLogs()->withoutGlobalScopes()->where('action', 'family_replied')->value('remarks'))->toBe('We will bring it on Friday.');
    $this->post('/m/north-madrasa/apply/status/reply', ['reply' => 'One more thing'])->assertSessionHasErrors('reply');
    // The page closes by itself.
    $this->travel(31)->minutes();
    $this->get('/m/north-madrasa/apply/status')->assertInertia(fn (Assert $page) => $page->where('application', null));
});

test('guessing numbers is stopped after a few tries', function () {
    $application = application($this->madrasa);
    $statuses = [];
    for ($try = 0; $try < 40; $try++) {
        $statuses[] = $this->post('/m/north-madrasa/apply/status', ['number' => $application->admission_number, 'phone' => '0300'.str_pad((string) $try, 7, '0', STR_PAD_LEFT)])->status();
    }
    expect($statuses)->toContain(429);
});

test('figures and files hold only what the reader may see', function () {
    [$city, $village] = [branchOf($this->madrasa, 'City'), branchOf($this->madrasa, 'Village')];
    $mine = application($this->madrasa, ['branch_id' => $city->id, 'student_name' => '=cmd|calc', 'source' => 'visit']);
    application($this->madrasa, ['branch_id' => $village->id, 'student_name' => 'Village Child']);
    application(admissionMadrasa('South Madrasa'), ['student_name' => 'Foreign Child']);
    openAs($this->owner, $this->madrasa);
    $this->patch(route('admin.admission-applications.status', $mine), ['status' => 'rejected', 'message' => 'No places left.']);

    $this->get(route('admin.admissions.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/admission-dashboard')
        ->where('figures.cards.total', 2)->where('figures.cards.new', 1)->where('figures.cards.rejected', 1)->where('figures.cards.rate', 0)
        ->has('figures.recent', 2)->has('figures.daily', 30)->has('figures.monthly', 12)
        ->where('figures.daily.29.total', 2)->where('figures.monthly.11.total', 2)->has('figures.by.branch', 2)->has('branches', 2));
    $this->get(route('admin.admissions.dashboard', ['branch_id' => $village->id]))->assertInertia(fn (Assert $page) => $page->where('figures.cards.total', 1)->where('figures.cards.rejected', 0));
    $this->get(route('admin.admissions.dashboard', ['to' => '2020-01-01']))->assertInertia(fn (Assert $page) => $page->where('figures.cards.total', 0)->where('figures.cards.rate', null));

    foreach (['daily', 'monthly', 'session', 'branch', 'program', 'source', 'channel', 'conversion', 'pending', 'approved', 'rejected', 'documents', 'assessments'] as $report) {
        $this->get(route('admin.admissions.reports', ['report' => $report]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/admission-reports')->where('report', $report));
        $csv = $this->get(route('admin.admissions.export', ['report' => $report]))->assertOk()->streamedContent();
        expect($csv)->not->toContain('Foreign Child')->and(substr_count(trim($csv), "\n"))->toBe(match ($report) {
            'branch', 'source' => 2, 'conversion' => 5, 'approved', 'assessments' => 0, default => 1,
        }, $report);
    }
    // A name that a spreadsheet would run as a formula is made harmless.
    expect($this->get(route('admin.admissions.export', ['report' => 'rejected']))->streamedContent())->toContain("'=cmd|calc");

    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa);
    $this->get(route('admin.admissions.dashboard', ['branch_id' => $village->id]))->assertInertia(fn (Assert $page) => $page->where('figures.cards.total', 0)->where('branches', []));
    $this->get(route('admin.admissions.dashboard'))->assertInertia(fn (Assert $page) => $page->where('figures.cards.total', 1));
    expect($this->get(route('admin.admissions.export', ['report' => 'pending']))->streamedContent())->not->toContain('Village Child');
    openAs(member($this->madrasa, Tenant::ROLE_STAFF, $city), $this->madrasa);
    $this->get(route('admin.admissions.dashboard'))->assertForbidden();
    $this->get(route('admin.admissions.export'))->assertForbidden();
});
