<?php

use App\Jobs\SendPlanReminders;
use App\Models\Plan;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanMoneyNotification;
use App\Notifications\PlanReminderNotification;
use App\Services\MadrasaSubscriptions;
use App\Services\PlanReminders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-12-26 08:00:00');
    $this->platform = User::factory()->create(['name' => 'Platform Owner']);
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->plan = Plan::create(['name' => 'Basic', 'monthly_price' => 2000, 'yearly_price' => 20000, 'is_active' => true]);
});

/**
 * A madrasa with an owner, whose trial or plan runs until a day.
 *
 * @param  array<string, mixed>  $columns
 * @return array{Tenant, User}
 */
function endingMadrasa(?string $endsOn, array $columns = [], string $name = 'North Madrasa'): array
{
    $madrasa = Tenant::create(['name' => $name]);
    $madrasa->forceFill(['is_trial' => true, 'access_ends_on' => $endsOn, ...$columns])->save();
    $owner = User::factory()->create();
    $madrasa->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    return [$madrasa, $owner];
}

/** @param array<string, mixed> $changes */
function lateInvoice(Tenant $madrasa, array $changes = []): PlanInvoice
{
    return PlanInvoice::query()->create([
        'tenant_id' => $madrasa->id, 'title' => 'Basic', 'amount' => 5000, 'issued_on' => '2026-12-01', 'due_on' => '2026-12-20',
        'request_key' => (string) Str::uuid(), ...$changes,
    ]);
}

/** @return list<string> what was told about a madrasa, the oldest first */
function toldAbout(Tenant $madrasa): array
{
    return PlatformAuditLog::query()->where('tenant_id', $madrasa->id)->where('action', 'like', 'reminded%')->orderBy('id')->get()
        ->map(fn (PlatformAuditLog $entry): string => Str::after($entry->action, 'reminded_').' '.$entry->note)->all();
}

function remindOn(string $day): int
{
    test()->travelTo("{$day} 08:00:00");

    return app(PlanReminders::class)->send();
}

/** The email as its reader sees it. */
function reminderText(User $reader, string $what): string
{
    $mail = Notification::sent($reader, PlanReminderNotification::class, fn (PlanReminderNotification $sent): bool => $sent->what === $what)->sole()->toMail($reader);

    return "{$mail->subject}: ".implode(' ', $mail->introLines);
}

test('a madrasa hears a week and a day before its trial ends, when it ended, and when it can only be read', function () {
    Notification::fake();
    [$madrasa, $owner] = endingMadrasa('2027-01-10');

    $sent = collect(['2026-12-26', '2027-01-02', '2027-01-03', '2027-01-04', '2027-01-09', '2027-01-10', '2027-01-11', '2027-01-17', '2027-01-18', '2027-01-19', '2027-02-20'])
        ->mapWithKeys(fn (string $day): array => [$day => remindOn($day)])->filter()->keys()->all();

    expect($sent)->toBe(['2027-01-03', '2027-01-09', '2027-01-11', '2027-01-18'])
        ->and(toldAbout($madrasa))->toBe(['week 2027-01-10', 'day 2027-01-10', 'ended 2027-01-10', 'read_only 2027-01-10'])
        ->and(reminderText($owner, 'reminded_week'))->toBe('Your free trial ends soon: The free trial of North Madrasa runs until 10 January 2027. Contact us before then to continue, so that your work is not interrupted. Nothing is deleted.')
        ->and(reminderText($owner, 'reminded_ended'))->toContain('ended on 10 January 2027', 'from 18 January 2027 records can only be read')
        ->and(reminderText($owner, 'reminded_read_only'))->toContain('Your free trial is over', 'until you have a plan');
    Notification::assertCount(4);
});

test('the day it says is the day the madrasa really becomes read-only', function () {
    Notification::fake();
    [$madrasa] = endingMadrasa('2027-01-10');

    $this->travelTo('2027-01-17 08:00:00');
    expect($madrasa->accessState())->toBe(Tenant::ACCESS_GRACE);
    $this->travelTo('2027-01-18 08:00:00');
    expect($madrasa->accessState())->toBe(Tenant::ACCESS_READ_ONLY);
});

test('it is told once, however often the work runs, and a night that was missed is made up for', function () {
    Notification::fake();
    [$madrasa] = endingMadrasa('2027-01-10');

    expect(remindOn('2027-01-06'))->toBe(1)->and(remindOn('2027-01-06'))->toBe(0)->and(remindOn('2027-01-07'))->toBe(0)
        ->and(toldAbout($madrasa))->toBe(['week 2027-01-10']);
    Notification::assertCount(1);
});

test('a new last day begins anew', function () {
    Notification::fake();
    [$madrasa] = endingMadrasa('2027-01-10');
    remindOn('2027-01-05');
    $madrasa->forceFill(['is_trial' => false, 'access_ends_on' => '2027-02-10'])->save();

    expect(remindOn('2027-01-11'))->toBe(0)->and(remindOn('2027-02-04'))->toBe(1)
        ->and(toldAbout($madrasa))->toBe(['week 2027-01-10', 'week 2027-02-10']);
});

test('only a plan that is paid for a year is told a month before', function (string $billing, int $sent) {
    Notification::fake();
    [$madrasa, $owner] = endingMadrasa('2027-01-20', ['is_trial' => false, 'plan_id' => $this->plan->id]);
    app(MadrasaSubscriptions::class)->begin($madrasa, $this->platform, $billing);

    expect(remindOn('2026-12-26'))->toBe($sent);
    if ($sent === 1) {
        expect(reminderText($owner, 'reminded_month'))->toContain('Your plan ends soon', 'Contact us before then to renew it');
    }
})->with([['yearly', 1], ['monthly', 0]]);

test('nobody is told about a madrasa that has no last day, is not active, ended long ago or was cancelled', function (?string $endsOn, array $columns) {
    Notification::fake();
    endingMadrasa($endsOn, $columns);

    expect(remindOn('2026-12-26'))->toBe(0);
    Notification::assertNothingSent();
})->with([
    'no last day' => [null, []],
    'waiting for approval' => ['2026-12-28', ['status' => 'pending']],
    'suspended' => ['2026-12-28', ['status' => 'suspended']],
    'deleted' => ['2026-12-28', ['status' => 'deleted']],
    'ended long ago' => ['2026-10-01', []],
]);

test('a madrasa that cancelled is not asked to renew', function () {
    Notification::fake();
    [$madrasa] = endingMadrasa('2027-01-20', ['is_trial' => false, 'plan_id' => $this->plan->id]);
    $plans = app(MadrasaSubscriptions::class);
    $plans->begin($madrasa, $this->platform, 'monthly');
    $plans->cancel($madrasa, $this->platform, '2026-12-28', 'They asked us to stop');

    expect(remindOn('2026-12-27'))->toBe(0)->and(toldAbout($madrasa))->toBe([]);
    Notification::assertSentTimes(PlanReminderNotification::class, 0);
});

test('only the owners of that madrasa are told, and not a switched-off account', function () {
    Notification::fake();
    [$madrasa, $owner] = endingMadrasa('2026-12-30');
    [, $stranger] = endingMadrasa('2027-06-30', name: 'South Madrasa');
    $admin = User::factory()->create();
    $madrasa->users()->attach($admin->id, ['role' => Tenant::ROLE_ADMIN]);
    $off = User::factory()->create();
    $off->forceFill(['is_active' => false])->save();
    $madrasa->users()->attach($off->id, ['role' => Tenant::ROLE_OWNER]);

    expect(remindOn('2026-12-26'))->toBe(1);
    Notification::assertSentTo($owner, PlanReminderNotification::class);
    Notification::assertNotSentTo([$stranger, $admin, $off], PlanReminderNotification::class);
});

test('a madrasa nobody can be told about is not written down as told', function () {
    Notification::fake();
    [$madrasa, $owner] = endingMadrasa('2026-12-30');
    $owner->forceFill(['is_active' => false])->save();

    expect(remindOn('2026-12-26'))->toBe(0)->and(toldAbout($madrasa))->toBe([]);
    $owner->forceFill(['is_active' => true])->save();
    expect(remindOn('2026-12-27'))->toBe(1);
});

test('each madrasa follows its own calendar', function () {
    Notification::fake();
    [$west] = endingMadrasa('2026-12-27', ['timezone' => 'America/Los_Angeles'], 'West');
    [$east] = endingMadrasa('2026-12-27', ['timezone' => 'Asia/Karachi'], 'East');

    // It is the 28th in Karachi and still the 27th in Los Angeles.
    $this->travelTo('2026-12-27 21:00:00');
    app(PlanReminders::class)->send();

    expect(toldAbout($west))->toBe(['day 2026-12-27'])->and(toldAbout($east))->toBe(['ended 2026-12-27']);
});

test('a late invoice is told once, with what is still to be paid', function () {
    Notification::fake();
    [$madrasa, $owner] = endingMadrasa(null);
    $invoice = lateInvoice($madrasa);
    PlanPayment::query()->forceCreate([
        'tenant_id' => $madrasa->id, 'invoice_id' => $invoice->id, 'amount' => 2000, 'paid_on' => '2026-12-10', 'method' => 'cash',
        'state' => PlanPayment::VERIFIED, 'request_key' => (string) Str::uuid(),
    ]);

    expect(remindOn('2026-12-26'))->toBe(1)->and(remindOn('2026-12-27'))->toBe(0)
        ->and(toldAbout($madrasa))->toBe(["invoice {$invoice->number()}"])
        ->and(reminderText($owner, 'reminded_invoice'))->toBe('An invoice for your plan is late: Rs 3,000 of invoice '.$invoice->number().' for North Madrasa had to be paid by 20 December 2026. If you have paid already, tell us on the page "Plan and payments".');
});

test('an invoice that is not late, is settled, cancelled, old or waits for our check is left in peace', function (array $changes, ?string $payment) {
    Notification::fake();
    [$madrasa] = endingMadrasa(null);
    $invoice = lateInvoice($madrasa, array_diff_key($changes, ['cancelled_at' => 1]));
    if (isset($changes['cancelled_at'])) {
        $invoice->forceFill(['cancelled_at' => $changes['cancelled_at']])->save();
    }
    if ($payment !== null) {
        PlanPayment::query()->forceCreate([
            'tenant_id' => $madrasa->id, 'invoice_id' => $invoice->id, 'amount' => 5000, 'paid_on' => '2026-12-10', 'method' => 'bank',
            'state' => $payment, 'request_key' => (string) Str::uuid(),
        ]);
    }

    expect(remindOn('2026-12-26'))->toBe(0);
    Notification::assertNothingSent();
})->with([
    'due today' => [['due_on' => '2026-12-26'], null],
    'old' => [['due_on' => '2026-11-01'], null],
    'cancelled' => [['cancelled_at' => '2026-12-21 10:00:00'], null],
    'paid' => [[], PlanPayment::VERIFIED],
    'waits for our check' => [[], PlanPayment::WAITING],
]);

test('when an email cannot be sent it is not written down as told, and the others still hear', function () {
    [$first, $owner] = endingMadrasa('2026-12-30');
    [$second] = endingMadrasa('2026-12-30', name: 'South Madrasa');
    Notification::shouldReceive('send')->twice()
        ->andReturnUsing(fn ($people) => $people->contains($owner) ? throw new RuntimeException('No mail server') : null);

    expect(remindOn('2026-12-26'))->toBe(1)->and(toldAbout($first))->toBe([])->and(toldAbout($second))->toBe(['week 2026-12-30']);
});

test('the platform owner sees in the history that the software told them', function () {
    Notification::fake();
    [$madrasa] = endingMadrasa('2026-12-30');
    remindOn('2026-12-26');

    $this->actingAs($this->platform)->get(route('platform.activity', ['group' => 'plans']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.data.0.action', 'reminded_week')->where('rows.data.0.note', '2026-12-30')
            ->where('rows.data.0.by', null)->where('rows.data.0.madrasa.id', $madrasa->id));
});

test('an email about the plan is in the language of its reader, also from the queue', function (?string $own, ?string $madrasas, string $subject) {
    [$madrasa, $owner] = endingMadrasa('2026-12-30', ['default_locale' => $madrasas]);
    $owner->forceFill(['locale' => $own])->save();
    remindOn('2026-12-26');
    PlanMoneyNotification::tell([$owner], 'invoice', $madrasa, 'INV-1', 500);

    $mails = app('mailer')->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage());
    expect($mails)->toHaveCount(2)->and($mails[0]->getSubject())->toBe($subject)
        ->and($mails[1]->getSubject())->toBe(__('New invoice for your plan', [], $own ?? $madrasas ?? 'en'))
        ->and(app()->getLocale())->toBe(config('app.locale'));
})->with([
    'their own' => ['ur', 'en', 'آپ کی مفت آزمائشی مدت جلد ختم ہو رہی ہے'],
    'that of the madrasa' => [null, 'ar', 'تنتهي تجربتكم المجانية قريبًا'],
    'English' => ['en', 'ur', 'Your free trial ends soon'],
]);

test('every reminder has its words in Urdu and Arabic', function (string $what, bool $trial) {
    $reminder = new PlanReminderNotification($what, 'North Madrasa', $trial, '2027-01-10', '2027-01-18', 'INV-0007', 1500);
    $reader = User::factory()->create();
    $english = $reminder->toMail($reader);
    foreach (['ur', 'ar'] as $locale) {
        app()->setLocale($locale);
        $mail = $reminder->toMail($reader);
        expect($mail->subject)->not->toBe($english->subject)->and(array_intersect($mail->introLines, $english->introLines))->toBe([])
            ->and($mail->actionText)->not->toBe($english->actionText)
            ->and($mail->introLines[0])->toContain('North Madrasa')->not->toContain(':');
    }
})->with(['reminded_month', 'reminded_day', 'reminded_ended', 'reminded_read_only', 'reminded_invoice'])->with([true, false]);

test('the reminders go out every morning', function () {
    // The schedule is only read once a command has run.
    Artisan::call('schedule:list');
    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => $event->description === SendPlanReminders::class);

    expect($event->expression)->toBe('0 9 * * *')->and($event->timezone)->toBe('Asia/Karachi')->and($event->onOneServer)->toBeTrue();
});
