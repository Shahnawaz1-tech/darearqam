<?php

use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionDocument;
use App\Models\AdmissionInterview;
use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** The admission overview: its figures, and the lists they open. */
beforeEach(function () {
    // The overview counts days on the clock of the madrasa. At this hour it is the same day there as on the server.
    $this->travelTo(now()->setTime(8, 0));
    config(['madrasa.public_tenant_id' => null, 'mail.default' => 'array']);
    Storage::fake('private');
    $this->madrasa = admissionMadrasa('North Madrasa');
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
});

/** An application of this status, sent some days ago. */
function sentApplication(Tenant $madrasa, string $status, array $more = [], int $daysAgo = 0): AdmissionApplication
{
    return owned($madrasa, AdmissionApplication::class, [
        'student_name' => 'Child', 'status' => $status, 'channel' => 'office', 'created_at' => now()->subDays($daysAgo),
        'submitted_at' => $status === 'draft' ? null : now()->subDays($daysAgo), ...$more,
    ]);
}

function plannedMeeting(Tenant $madrasa, AdmissionApplication $application, string $model, int $inDays, array $more = []): void
{
    owned($madrasa, $model, [
        'admission_application_id' => $application->id, 'scheduled_on' => now()->addDays($inDays)->toDateString(), 'status' => 'scheduled',
        ...($model === AdmissionAssessment::class ? ['name' => 'Reading', 'category' => 'quran', 'total_marks' => 100, 'passing_marks' => 40] : []), ...$more,
    ]);
}

test('every figure opens a list with as many applications as it says', function () {
    $draft = sentApplication($this->madrasa, 'draft');
    sentApplication($this->madrasa, 'pending');
    $papers = sentApplication($this->madrasa, 'under_review');
    foreach ([$papers, $draft] as $application) {
        owned($this->madrasa, AdmissionDocument::class, ['admission_application_id' => $application->id, 'disk' => 'private', 'path' => 'x', 'original_filename' => 'x.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1, 'status' => 'submitted']);
    }
    plannedMeeting($this->madrasa, sentApplication($this->madrasa, 'assessment_scheduled'), AdmissionAssessment::class, -2);
    plannedMeeting($this->madrasa, sentApplication($this->madrasa, 'interview_scheduled'), AdmissionInterview::class, 0);
    plannedMeeting($this->madrasa, sentApplication($this->madrasa, 'interview_scheduled'), AdmissionInterview::class, 3);
    sentApplication($this->madrasa, 'approved');
    sentApplication($this->madrasa, 'rejected');
    sentApplication($this->madrasa, 'enrolled');
    sentApplication($this->madrasa, 'enrolled', ['confirmed_at' => now()]);
    openAs($this->owner, $this->madrasa);

    $figures = $this->get(route('admin.admissions.dashboard'))->assertOk()->viewData('page')['props']['figures'];
    $waiting = array_column($figures['waiting'], 'total', 'key');
    expect($figures['cards']['total'])->toBe(9)->and($figures['cards']['open'])->toBe(5)
        ->and($waiting)->toBe(['new' => 1, 'papers' => 1, 'late_results' => 1, 'today' => 1, 'to_enroll' => 1, 'to_confirm' => 1]);

    $lists = ['received' => $figures['cards']['total'], 'open' => $figures['cards']['open'], ...array_diff_key($waiting, ['new' => 0, 'to_enroll' => 0])];
    foreach ($lists as $show => $total) {
        $this->get(route('admin.admission-applications.index', ['show' => $show]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('applications.total', $total)->where('filters.show', $show));
    }
    // Without it, or with a word that means nothing, the list is whole.
    foreach ([[], ['show' => 'everything']] as $query) {
        $this->get(route('admin.admission-applications.index', $query))
            ->assertInertia(fn (Assert $page) => $page->where('applications.total', 10)->where('filters.show', ''));
    }
    $this->get(route('admin.admission-applications.index', ['show' => 'open', 'status' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page->where('applications.total', 1));
});

test('the next tests and interviews come in order, and only those the reader may see', function () {
    [$city, $village] = [branchOf($this->madrasa, 'City'), branchOf($this->madrasa, 'Village')];
    $child = fn (string $name, $branch) => sentApplication($this->madrasa, 'assessment_scheduled', ['student_name' => $name, 'branch_id' => $branch->id]);
    plannedMeeting($this->madrasa, $child('Later', $city), AdmissionAssessment::class, 2);
    plannedMeeting($this->madrasa, $child('No time', $city), AdmissionInterview::class, 0);
    plannedMeeting($this->madrasa, $child('Morning', $city), AdmissionAssessment::class, 0, ['scheduled_time' => '09:00']);
    plannedMeeting($this->madrasa, $child('Past', $city), AdmissionAssessment::class, -1);
    plannedMeeting($this->madrasa, $child('Called off', $city), AdmissionInterview::class, 1, ['status' => 'cancelled']);
    plannedMeeting($this->madrasa, $child('Village', $village), AdmissionInterview::class, 1);
    $south = admissionMadrasa('South Madrasa');
    plannedMeeting($south, sentApplication($south, 'interview_scheduled', ['student_name' => 'Foreign']), AdmissionInterview::class, 0);
    $names = fn () => array_column($this->get(route('admin.admissions.dashboard'))->assertOk()->viewData('page')['props']['figures']['upcoming'], 'student');

    openAs($this->owner, $this->madrasa);
    expect($names())->toBe(['Morning', 'No time', 'Village', 'Later']);

    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa);
    expect($names())->toBe(['Morning', 'No time', 'Later']);
    $this->get(route('admin.admission-applications.index', ['show' => 'today']))
        ->assertInertia(fn (Assert $page) => $page->where('applications.total', 2));
    $this->get(route('admin.admission-applications.index', ['show' => 'received']))
        ->assertInertia(fn (Assert $page) => $page->where('applications.total', 5));
});

test('the chart follows the chosen dates', function () {
    sentApplication($this->madrasa, 'pending', daysAgo: 40);
    openAs($this->owner, $this->madrasa);
    $day = fn (int $ago): string => now()->subDays($ago)->toDateString();
    $figures = fn (array $query) => $this->get(route('admin.admissions.dashboard', $query))->assertOk()->viewData('page')['props']['figures'];

    expect($figures([])['daily'])->toHaveCount(30)->and(array_sum(array_column($figures([])['daily'], 'total')))->toBe(0);
    $chosen = $figures(['from' => $day(42), 'to' => $day(39)])['daily'];
    expect(array_column($chosen, 'total', 'key'))->toBe([$day(42) => 0, $day(41) => 0, $day(40) => 1, $day(39) => 0]);
    expect($figures(['from' => $day(6)])['daily'])->toHaveCount(7);
    // The last day comes first: nothing to draw, and no error.
    expect($figures(['from' => $day(1), 'to' => $day(5)])['daily'])->toBe([]);
});

test('the session, its last day and the switch for the website are told to the right people', function () {
    openAs($this->owner, $this->madrasa);
    $this->get(route('admin.admissions.dashboard'))->assertInertia(fn (Assert $page) => $page->where('season', null)->where('online.open', true));

    admissionClass($this->madrasa);
    $session = AcademicSession::query()->withoutGlobalScopes()->sole();
    $session->forceFill(['admissions_open_at' => now()->subWeek(), 'admissions_close_at' => now()->addDays(5)])->saveQuietly();
    $this->get(route('admin.admissions.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('season.name', '2026-27')->where('season.open', true)->where('season.days_left', 5));
    $session->forceFill(['admissions_close_at' => now()->subDay()])->saveQuietly();
    $this->get(route('admin.admissions.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('season.open', false)->where('season.days_left', null)->where('online.reason', 'session'));

    // A branch admin reads the overview, but cannot open the website's form.
    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, branchOf($this->madrasa, 'City')), $this->madrasa);
    $this->get(route('admin.admissions.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('online', null));
    openAs(member($this->madrasa, Tenant::ROLE_STAFF), $this->madrasa);
    $this->get(route('admin.admissions.dashboard'))->assertForbidden();
    $this->get(route('admin.admission-applications.index', ['show' => 'open']))->assertForbidden();
});
