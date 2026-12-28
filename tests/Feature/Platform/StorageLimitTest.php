<?php

use App\Http\Middleware\EnsureStorageRoom;
use App\Models\AdmissionDocument;
use App\Models\Homework;
use App\Models\MadrasaClass;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlanReminderNotification;
use App\Services\MadrasaStorage;
use App\Services\PlanReminders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['madrasa.public_tenant_id' => null]);
    Notification::fake();
    Storage::fake('private');
    Storage::fake('public');
    $this->travelTo('2026-12-27 08:00:00');
    $this->platform = User::factory()->create();
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    $this->class = owned($this->madrasa, MadrasaClass::class, ['name' => 'Hifz', 'session' => '2026', 'is_active' => true]);
    $this->studentUser = member($this->madrasa, Tenant::ROLE_STUDENT);
    $this->student = owned($this->madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'class_id' => $this->class->id, 'user_id' => $this->studentUser->id]);
});

/** Puts a file of so many KB in a madrasa's folder, as it lies there after an upload. */
function lyingFile(Tenant $madrasa, string $path, int $kilobytes, string $disk = 'private'): string
{
    Storage::disk($disk)->put($path = "tenants/{$madrasa->id}/{$path}", str_repeat('x', $kilobytes * 1024));

    return $path;
}

/** One MB is allowed, and so many KB of it are used. */
function nearlyFull(Tenant $madrasa, int $kilobytes = 1020): void
{
    lyingFile($madrasa, 'homework/old.pdf', $kilobytes);
    $madrasa->forceFill(['storage_limit_override' => 1])->save();
    app(MadrasaStorage::class)->count($madrasa);
}

function pdfOf(int $kilobytes): UploadedFile
{
    return UploadedFile::fake()->createWithContent('paper.pdf', '%PDF-1.4 '.str_repeat('x', $kilobytes * 1024 - 9));
}

function kilobytesOf(Tenant $madrasa): ?int
{
    $bytes = $madrasa->fresh()->storage_bytes;

    return $bytes === null ? null : intdiv($bytes, 1024);
}

test('its own number comes first, then the plan, then the trial, and nothing means no limit', function () {
    $this->actingAs($this->platform)->put(route('platform.plans.settings'), ['trial_days' => 30, 'grace_days' => 7, 'trial_storage_limit' => 512])->assertSessionHasNoErrors();
    $limit = fn (): ?int => app(MadrasaStorage::class)->limit($this->madrasa->fresh());

    expect($limit())->toBeNull();
    $this->madrasa->forceFill(['is_trial' => true])->save();
    expect($limit())->toBe(512 * 1024 * 1024);
    $this->post(route('platform.plans.store'), ['name' => 'Small', 'storage_limit' => 5120, 'is_active' => true])->assertSessionHasNoErrors();
    $plan = Plan::query()->sole();
    $this->madrasa->forceFill(['plan_id' => $plan->id])->save();
    expect($limit())->toBe(5 * 1024 ** 3);

    $this->put(route('platform.madrasas.subscription', $this->madrasa), ['plan_id' => $plan->id, 'billing' => 'monthly', 'storage_limit_override' => 10240])->assertSessionHasNoErrors();
    expect($limit())->toBe(10 * 1024 ** 3)
        ->and(PlatformAuditLog::query()->where('action', 'subscription_changed')->sole()->changes)->toMatchArray(['storage_limit_override' => [null, 10240]]);
    $this->put(route('platform.madrasas.subscription', $this->madrasa), ['plan_id' => $plan->id, 'billing' => 'monthly', 'storage_limit_override' => ''])->assertSessionHasNoErrors();
    $this->patch(route('platform.plans.update', $plan), ['name' => 'Small', 'storage_limit' => '', 'is_active' => true])->assertSessionHasNoErrors();
    expect($limit())->toBeNull();

    foreach ([0, -5, 'much', 1000001] as $wrong) {
        $this->patch(route('platform.plans.update', $plan), ['name' => 'Small', 'storage_limit' => $wrong, 'is_active' => true])->assertSessionHasErrors('storage_limit');
        $this->put(route('platform.madrasas.subscription', $this->madrasa), ['storage_limit_override' => $wrong])->assertSessionHasErrors('storage_limit_override');
        $this->put(route('platform.plans.settings'), ['trial_days' => 30, 'grace_days' => 7, 'trial_storage_limit' => $wrong])->assertSessionHasErrors('trial_storage_limit');
    }
});

test('a full madrasa refuses a new file at its own field, on every form, and saves nothing', function (string $who, Closure $url, string $field) {
    nearlyFull($this->madrasa);
    $files = Storage::disk('private')->allFiles();

    openAs($this->{$who}, $this->madrasa)->post($url->call($this), Arr::undot([$field => pdfOf(100)]))->assertSessionHasErrors($field);

    expect(session('errors')->first($field))->toContain($who === 'owner' ? 'There is no room for this file' : 'Please tell its office')
        ->and(Storage::disk('private')->allFiles())->toBe($files)->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(kilobytesOf($this->madrasa))->toBe(1020);
})->with([
    'the logo' => ['owner', fn () => route('admin.settings.logo.update'), 'logo'],
    'a picture of the website' => ['owner', fn () => route('admin.homepage.image', 'hero'), 'image'],
    'a book of the website' => ['owner', fn () => route('admin.homepage.entries.store', 'library'), 'file'],
    'the bill of an expense' => ['owner', fn () => route('admin.expenses.store'), 'bill'],
    'a QR code to pay with' => ['owner', fn () => route('admin.fees.payment-accounts.store'), 'qr'],
    'the photo of a new student' => ['owner', fn () => route('admin.students.store'), 'photo'],
    'a paper of a student' => ['owner', fn () => route('admin.students.documents.store', $this->student), 'file'],
    'a paper of an application' => ['owner', fn () => route('admin.admission-applications.store'), 'documents.7'],
    'homework' => ['owner', fn () => route('admin.homework.store'), 'attachment'],
    'leave of someone who works there' => ['owner', fn () => route('staff.attendance.leave.store'), 'document'],
    'leave of a student' => ['studentUser', fn () => route('student.leave.store'), 'document'],
    'the answer of a student' => ['studentUser', fn () => route('student.homework.submit', owned($this->madrasa, Homework::class, [
        'class_id' => $this->class->id, 'title' => 'Page 12', 'due_at' => now()->addDay(), 'created_by' => $this->owner->id,
    ])), 'file'],
]);

test('everything without a file keeps working when it is full, and freed room can be used at once', function () {
    nearlyFull($this->madrasa);
    $paper = fn (int $kilobytes): array => ['type' => 'b_form', 'title' => 'B-Form', 'file' => pdfOf($kilobytes)];
    $url = route('admin.students.documents.store', $this->student);

    openAs($this->owner, $this->madrasa)->post($url, $paper(100))->assertSessionHasErrors('file');
    $this->patch(route('admin.settings.update'), ['name' => 'North Madrasa of Lahore'])->assertSessionDoesntHaveErrors(['file', 'logo']);
    // A small one still fits.
    $this->post($url, $paper(2))->assertSessionHasNoErrors();
    expect(StudentDocument::query()->withoutGlobalScopes()->count())->toBe(1)->and(kilobytesOf($this->madrasa))->toBe(1022);

    Storage::disk('private')->delete("tenants/{$this->madrasa->id}/homework/old.pdf");
    $this->post($url, $paper(100))->assertSessionHasNoErrors();
    // Counted anew: only the two papers are left.
    expect(kilobytesOf($this->madrasa))->toBe(102);
});

test('a page that asks for data gets the refusal as data', function () {
    nearlyFull($this->madrasa);

    openAs($this->owner, $this->madrasa)->postJson(route('admin.expenses.store'), ['bill' => pdfOf(100)])->assertUnprocessable()->assertJsonValidationErrors('bill');
});

test('a file the form refuses takes no room', function () {
    nearlyFull($this->madrasa, 100);

    openAs($this->owner, $this->madrasa)->post(route('admin.students.documents.store', $this->student), ['file' => pdfOf(50)])->assertSessionHasErrors('title');
    expect(kilobytesOf($this->madrasa))->toBe(100);
    openAs($this->studentUser, $this->madrasa)->post(route('admin.expenses.store'), ['bill' => pdfOf(50)])->assertForbidden();
    expect(kilobytesOf($this->madrasa))->toBe(100);
});

test('of two uploads at once only one gets the last room', function () {
    nearlyFull($this->madrasa, 900);
    $storage = app(MadrasaStorage::class);
    // Both looked before either was saved.
    [$one, $two] = [$this->madrasa->fresh(), $this->madrasa->fresh()];
    lyingFile($this->madrasa, 'homework/first.pdf', 100);

    expect($storage->take($one, 100 * 1024))->toBeTrue()->and($storage->take($two, 100 * 1024))->toBeFalse()
        ->and($storage->take($two, 24 * 1024))->toBeTrue();
});

test('without a limit nothing is refused, and what was never counted stays so until it is counted', function () {
    lyingFile($this->madrasa, 'homework/old.pdf', 3000);
    $url = route('admin.students.documents.store', $this->student);

    openAs($this->owner, $this->madrasa)->post($url, ['type' => 'b_form', 'title' => 'B-Form', 'file' => pdfOf(10)])->assertSessionHasNoErrors();
    expect(kilobytesOf($this->madrasa))->toBeNull();
    $this->get(route('admin.plan.index'))->assertInertia(fn (Assert $page) => $page->where('usage.3', ['kind' => 'storage', 'used' => 3010 * 1024, 'limit' => null]));
    expect(kilobytesOf($this->madrasa))->toBe(3010);

    // Never counted, and full from the first day of its limit.
    $this->madrasa->forceFill(['storage_limit_override' => 1, 'storage_bytes' => null])->save();
    $this->post($url, ['type' => 'b_form', 'title' => 'Again', 'file' => pdfOf(10)])->assertSessionHasErrors('file');
    expect(kilobytesOf($this->madrasa))->toBe(3010);
});

test('the application of a family always arrives, and counts', function () {
    $madrasa = admissionMadrasa('South Madrasa');
    nearlyFull($madrasa, 1024);
    $photo = documentType($madrasa, 'STUDENT_PHOTO');

    $this->post('/m/south-madrasa/apply', familyForm($madrasa, ['documents' => [$photo => UploadedFile::fake()->image('ali.jpg')->size(300)]]))->assertSessionHasNoErrors();
    expect(AdmissionDocument::query()->withoutGlobalScopes()->count())->toBe(1)->and(kilobytesOf($madrasa))->toBe(1324);

    // Refused by the form, so nothing came.
    $this->post('/m/south-madrasa/apply', familyForm($madrasa, ['student_name' => '', 'documents' => [$photo => UploadedFile::fake()->image('ali.jpg')->size(300)]]))->assertSessionHasErrors('student_name');
    expect(kilobytesOf($madrasa))->toBe(1324);
});

test('a proof of payment and the photo of a person are never refused, and do not count', function () {
    nearlyFull($this->madrasa, 1024);

    openAs($this->owner, $this->madrasa)->post(route('admin.plan.pay'), [
        'amount' => 5000, 'paid_on' => '2026-12-25', 'method' => 'mobile', 'reference' => 'JC-55', 'invoice_id' => '', 'request_key' => (string) Str::uuid(),
        'proof' => UploadedFile::fake()->image('receipt.jpg')->size(300),
    ])->assertSessionHasNoErrors();
    $this->patch(route('profile.update'), ['name' => $this->owner->name, 'email' => $this->owner->email, 'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300)])->assertSessionDoesntHaveErrors('avatar');
    openAs($this->studentUser, $this->madrasa)->post(route('student.profile.photo.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])->assertSessionHasNoErrors();

    expect(Storage::disk('private')->allFiles("tenants/{$this->madrasa->id}/plan-payments"))->toHaveCount(1)
        ->and(kilobytesOf($this->madrasa))->toBe(1024)
        ->and(app(MadrasaStorage::class)->count($this->madrasa))->toBe(1024 * 1024);
});

test('the files of one madrasa never count for another', function () {
    $other = Tenant::create(['name' => 'Other Madrasa']);
    // Its number begins with the number of the first one.
    $long = Tenant::create(['name' => 'Long Number']);
    $long->forceFill(['id' => (int) "{$this->madrasa->id}7"])->save();
    lyingFile($this->madrasa, 'homework/a.pdf', 10);
    lyingFile($this->madrasa, 'branding/logo.png', 5, 'public');
    lyingFile($other, 'homework/b.pdf', 200);
    lyingFile($long, 'homework/c.pdf', 3000);
    Storage::disk('public')->put('avatars/me.jpg', str_repeat('x', 5000));

    $this->artisan('madrasa:count-files')->assertSuccessful();
    expect([kilobytesOf($this->madrasa), kilobytesOf($other), kilobytesOf($long)])->toBe([15, 200, 3000]);

    // Someone who works in both: only the open one is asked.
    nearlyFull($other, 1024);
    $other->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
    $url = route('admin.expenses.store');
    openAs($this->owner, $other)->post($url, ['bill' => pdfOf(10)])->assertSessionHasErrors('bill');
    openAs($this->owner, $this->madrasa)->post($url, ['bill' => pdfOf(10)])->assertSessionDoesntHaveErrors('bill');
});

test('every night the files are counted anew, also when one madrasa has a problem', function () {
    $second = Tenant::create(['name' => 'Second']);
    lyingFile($second, 'homework/a.pdf', 10);
    $this->madrasa->forceFill(['storage_bytes' => 999])->save();
    $updated = $this->madrasa->fresh()->updated_at;
    $this->travel(1)->days();

    $this->artisan('madrasa:count-files')->assertSuccessful();
    expect(kilobytesOf($this->madrasa))->toBe(0)->and(kilobytesOf($second))->toBe(10)
        // Nobody changed the madrasa itself.
        ->and($this->madrasa->fresh()->updated_at->equalTo($updated))->toBeTrue();

    $this->mock(MadrasaStorage::class, function ($storage) use ($second): void {
        $storage->shouldReceive('count')->with(Mockery::on(fn (Tenant $madrasa): bool => $madrasa->is($this->madrasa)))->once()->andThrow(new RuntimeException('The disk is gone.'));
        $storage->shouldReceive('count')->with(Mockery::on(fn (Tenant $madrasa): bool => $madrasa->is($second)))->once()->andReturn(5);
    });
    $this->artisan('madrasa:count-files')->assertFailed();

    Artisan::call('schedule:list');
    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'madrasa:count-files'));
    expect($event->expression)->toBe('30 1 * * *')->and($event->timezone)->toBe('Asia/Karachi')->and($event->onOneServer)->toBeTrue();
});

test('the owners hear once a month that it is nearly full', function () {
    $clerk = member($this->madrasa, Tenant::ROLE_ADMIN);
    $send = function (string $day): int {
        $this->travelTo("{$day} 09:00:00");

        return app(PlanReminders::class)->send();
    };

    nearlyFull($this->madrasa, 921);
    expect($send('2026-12-27'))->toBe(0);
    app(MadrasaStorage::class)->add($this->madrasa, 1024);
    expect([$send('2026-12-28'), $send('2026-12-29'), $send('2027-01-27'), $send('2027-01-29'), $send('2027-01-30')])->toBe([1, 0, 0, 1, 0])
        ->and(PlatformAuditLog::query()->where('action', 'reminded_storage')->get()->map(fn (PlatformAuditLog $entry): array => [$entry->tenant_id, $entry->note, $entry->actor_id])->all())
        ->toBe([[$this->madrasa->id, '90%', null], [$this->madrasa->id, '90%', null]]);
    Notification::assertSentToTimes($this->owner, PlanReminderNotification::class, 2);
    Notification::assertNotSentTo($clerk, PlanReminderNotification::class);
});

test('nobody is told without a limit, or when nothing can be uploaded anyway', function (array $change) {
    nearlyFull($this->madrasa, 1024);
    $this->madrasa->forceFill($change)->save();
    app(PlanReminders::class)->send();

    expect(PlatformAuditLog::query()->where('action', 'reminded_storage')->exists())->toBeFalse();
})->with([
    'no limit' => [['storage_limit_override' => null]],
    'a larger limit' => [['storage_limit_override' => 2]],
    'suspended' => [['status' => Tenant::STATUS_SUSPENDED]],
    'only to be read' => [['access_ends_on' => '2026-01-31']],
]);

test('the email says how much is used, in the language of its reader', function () {
    $email = new PlanReminderNotification('reminded_storage', 'North Madrasa', used: '4.6', limit: '5');
    $lines = function (string $locale) use ($email): array {
        app()->setLocale($locale);
        $mail = $email->toMail($this->owner);

        return [$mail->subject, ...$mail->introLines];
    };
    $english = $lines('en');

    expect($english)->toBe(['Your room for files is nearly full', 'The files of North Madrasa take 4.6 of 5 GB. When it is full, no new files can be uploaded, but everything else keeps working. Delete files that are not needed, or contact us for more room.', 'Nothing is deleted.'])
        ->and(array_intersect($lines('ur'), $english))->toBe([])->and($lines('ur')[1])->toContain('4.6', 'North Madrasa')->not->toContain(':')
        ->and(array_intersect($lines('ar'), $english))->toBe([])->and($lines('ar')[1])->toContain('4.6', 'North Madrasa')->not->toContain(':');
});

test('the pages show what is used and who is nearly full', function () {
    nearlyFull($this->madrasa, 1000);
    openAs($this->owner, $this->madrasa)->get(route('admin.plan.index'))->assertInertia(fn (Assert $page) => $page
        ->has('usage', 4)->where('usage.3', ['kind' => 'storage', 'used' => 1000 * 1024, 'limit' => 1024 * 1024]));

    $this->actingAs($this->platform)->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('madrasa.storage_limit', 1)->where('madrasa.storage_limit_override', 1)->where('usage.storage', 1000 * 1024));
    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page
        ->where('nearLimit', [['id' => $this->madrasa->id, 'name' => 'North Madrasa', 'kind' => 'storage', 'used' => 1000 * 1024, 'limit' => 1024 * 1024]]));
    $this->get(route('platform.plans.index'))->assertInertia(fn (Assert $page) => $page->where('settings.trial_storage_limit', null));

    $this->madrasa->forceFill(['storage_limit_override' => 2])->save();
    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page->where('nearLimit', []));
});

test('no new way to save a file goes past the check', function () {
    // Every form goes through the check, except where no page sends it.
    $past = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => array_diff($route->methods(), ['GET', 'HEAD']) !== [] && ! in_array('web', $route->gatherMiddleware(), true))
        ->map(fn (Route $route): ?string => $route->getName())->filter(fn (?string $name): bool => $name === null || ! str_starts_with($name, 'boost.'))->sort()->values()->all();
    // The news of WhatsApp only changes how a message stands; it brings no file.
    expect($past)->toBe(['gateways.back', 'gateways.news', 'offline.sync', 'webhooks.whatsapp'])
        ->and(app(Kernel::class)->getMiddlewareGroups()['web'])->toContain(EnsureStorageRoom::class);

    // Whoever adds one here: does a full madrasa refuse it? Add it to the test above, or say in EnsureStorageRoom why not.
    $places = collect(File::allFiles(app_path()))->filter(fn (SplFileInfo $file): bool => str_contains(File::get($file->getPathname()), 'tenants/'))
        ->map(fn (SplFileInfo $file): string => $file->getBasename('.php'))->sort()->values()->all();
    expect($places)->toBe([
        'AdmissionConversion', 'AdmissionDocumentController', 'AdmissionDocuments', 'ExpenseController', 'HomepageController', 'HomeworkController',
        'HomeworkSubmissionController', 'LeaveRequestController', 'LeaveRequestService', 'MadrasaBackup', 'MadrasaLogo', 'MadrasaStorage',
        'PaymentAccountController', 'PlanBilling', 'PrivateStudentFileController', 'PublicImage', 'SendsPaymentProof', 'StudentActionController',
        'StudentController', 'StudentProfileController',
    ]);

    // Books are saved on "local", which is the folder that is counted as "private".
    expect(config('filesystems.disks.local.root'))->toBe(config('filesystems.disks.private.root'));
});

test('uploads keep working on a server whose database is not updated yet', function () {
    $madrasa = admissionMadrasa('South Madrasa');
    $photo = documentType($madrasa, 'STUDENT_PHOTO');
    Schema::dropColumns('tenants', ['storage_limit_override', 'storage_bytes', 'storage_counted_at']);

    openAs($this->owner, $this->madrasa)->post(route('admin.students.documents.store', $this->student), ['type' => 'b_form', 'title' => 'B-Form', 'file' => pdfOf(10)])->assertSessionHasNoErrors();
    $this->post('/m/south-madrasa/apply', familyForm($madrasa, ['documents' => [$photo => UploadedFile::fake()->image('ali.jpg')]]))->assertSessionHasNoErrors();
    expect(StudentDocument::query()->withoutGlobalScopes()->count())->toBe(1)->and(AdmissionDocument::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('sizes are said in GB, to one tenth', function (int $megabytes, string $said) {
    expect(MadrasaStorage::gigabytes($megabytes * MadrasaStorage::MB))->toBe($said);
})->with([[0, '0'], [102, '0.1'], [512, '0.5'], [4700, '4.6'], [5120, '5'], [102400, '100']]);
