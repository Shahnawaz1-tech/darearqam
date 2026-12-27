<?php

use App\Models\User;
use App\Services\ServerCheck;
use App\Services\ServerErrors;
use App\Services\ServerWatch;
use App\Services\SiteBackup;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    Storage::fake('private');
    $this->folder = Storage::disk('private')->path('watch');
    config(['watch.folder' => $this->folder, 'queue.default' => 'database', 'filesystems.links' => [], 'backup.second_place' => null]);
    $this->owner = User::factory()->create(['email' => 'owner@platform.test', 'locale' => 'en']);
    $this->owner->forceFill(['is_platform_admin' => true, 'registration_status' => 'approved'])->save();
    // Only the points this file breaks: a backup has tests of its own.
    $place = app(SiteBackup::class)->place();
    $place->begin($name = now()->format('Ymd-His'));
    $place->finish($name, ['databases' => [], 'files' => $place->listFiles($name, [])]);
    serverAlive();
});

function serverAlive(string ...$who): void
{
    foreach ($who ?: [ServerCheck::SCHEDULER, ServerCheck::WORKER] as $one) {
        ServerCheck::beat($one);
    }
}

/** The watcher as the server runs it every five minutes, and all emails that left so far. */
function watchFor(int $minutes = 0, string ...$alive): string
{
    for ($i = 0; $i < $minutes; $i += 5) {
        test()->travel(5)->minutes();
        if ($alive !== []) {
            serverAlive(...$alive);
        }
        Artisan::call('server:watch');
    }
    if ($minutes === 0) {
        Artisan::call('server:watch');
    }

    return Artisan::output();
}

/** @return list<string> Receiver, subject and text of each email. */
function mailsOut(): array
{
    return app('mailer')->getSymfonyTransport()->messages()->map(function ($sent): string {
        $mail = $sent->getOriginalMessage();

        return $mail->getTo()[0]->getAddress().' | '.$mail->getSubject().' | '.$mail->getTextBody();
    })->all();
}

test('while all is well nobody hears anything', function () {
    expect(watchFor(30, 'scheduler', 'worker'))->toContain('Nothing new to tell')->and(mailsOut())->toBe([])
        ->and(app(ServerWatch::class)->awake())->toBeTrue();
});

test('a worker that is gone is told once, by an email that needs no worker, and again when it is back', function () {
    $helper = User::factory()->create();
    $helper->forceFill(['platform_role' => 'support'])->save();
    $gone = User::factory()->create();
    $gone->forceFill(['is_platform_admin' => true, 'is_active' => false])->save();

    watchFor(20, 'scheduler');
    expect(mailsOut())->toBe([]);
    watchFor(10, 'scheduler');
    expect(mailsOut())->toHaveCount(1)
        ->and(mailsOut()[0])->toStartWith('owner@platform.test | Something on the server is broken: Work in the background')->toContain('queue:work', route('platform.server'))
        ->and(DB::table('jobs')->count())->toBe(0);

    watchFor(30, 'scheduler');
    expect(mailsOut())->toHaveCount(1);
    // A day later it is said again: the first email may have been overlooked.
    $this->travel(24)->hours();
    watchFor(5, 'scheduler');
    expect(mailsOut())->toHaveCount(2);

    watchFor(10, 'scheduler', 'worker');
    expect(mailsOut())->toHaveCount(3)->and(mailsOut()[2])->toContain('In order again: Work in the background');
});

test('a scheduler that stands still is noticed, because the watcher does not hang on it', function () {
    expect(collect(app(Schedule::class)->events())->pluck('command')->filter(fn ($command) => str_contains((string) $command, 'server:watch')))->toBeEmpty();
    watchFor(15, 'worker');
    expect(mailsOut())->toHaveCount(1)->and(mailsOut()[0])->toContain('Daily and hourly work', 'schedule:run');
});

test('something that is over after a moment is told to nobody', function () {
    watchFor(10, 'worker');
    expect(json_decode(file_get_contents($this->folder.'/notes.json'), true)['troubles'])->toHaveKey('scheduler');
    watchFor(10, 'scheduler', 'worker');
    expect(mailsOut())->toBe([]);
});

test('a database that does not answer is told although the owners stand in it', function () {
    watchFor();
    expect(file_get_contents($this->folder.'/notes.json'))->not->toContain('owner@platform.test');

    $working = DB::getDefaultConnection();
    config(['database.connections.gone' => [...config('database.connections.sqlite'), 'database' => $this->folder.'/not-there.sqlite']]);
    DB::setDefaultConnection('gone');
    watchFor(10);
    // As on a public server: a developer sees the whole error.
    config(['app.debug' => false]);
    $up = $this->get('/up');
    DB::setDefaultConnection($working);

    expect(mailsOut())->toHaveCount(1)->and(mailsOut()[0])->toContain('owner@platform.test', 'Database', 'does not answer')->not->toContain('not-there');
    $up->assertStatus(500)->assertDontSee('not-there')->assertDontSee('SQLSTATE');
    serverAlive();
    watchFor();
    expect(mailsOut())->toHaveCount(2)->and(mailsOut()[1])->toContain('In order again: Database');
});

test('an owner reads it in their own language', function () {
    $second = User::factory()->create(['email' => 'second@platform.test', 'locale' => 'ur']);
    $second->forceFill(['is_platform_admin' => true, 'registration_status' => 'approved'])->save();
    watchFor(15, 'worker');
    expect(mailsOut())->toHaveCount(2)->and(mailsOut()[0])->toContain('Something on the server is broken')
        ->and(mailsOut()[1])->toStartWith('second@platform.test')->toContain('سرور پر کچھ خراب ہے', 'روزانہ اور ہر گھنٹے کا کام')->not->toContain('broken')
        ->not->toContain('Whoops')->not->toContain('trouble clicking')
        ->and(app()->getLocale())->toBe(config('app.locale'));

    [$english, $urdu] = app('mailer')->getSymfonyTransport()->messages()->map(fn ($sent): string => $sent->getOriginalMessage()->getHtmlBody())->all();
    expect($urdu)->toContain('dir="rtl"', 'text-align: right !important')->and($english)->toContain('dir="ltr"')->not->toContain('rtl');
});

test('what could not be sent is tried again, and the page says that it failed', function () {
    $refuse = true;
    Event::listen(MessageSending::class, function () use (&$refuse) {
        return $refuse ? throw new TransportException('535 wrong password for owner@platform.test') : null;
    });
    expect(watchFor(15, 'worker'))->toContain('Nobody could be told', 'in the log')->not->toContain('535')
        ->and(app(ServerWatch::class)->wasRefused())->toBeTrue()->and(mailsOut())->toBe([]);

    $refuse = false;
    watchFor(5, 'worker');
    expect(mailsOut())->toHaveCount(1)->and(mailsOut()[0])->toContain('Daily and hourly work', 'TransportException')->not->toContain('535')
        ->and(app(ServerWatch::class)->wasRefused())->toBeFalse();
});

test('one address that is refused does not bring the others the same email again', function () {
    $second = User::factory()->create(['email' => 'second@platform.test']);
    $second->forceFill(['is_platform_admin' => true, 'registration_status' => 'approved'])->save();
    Event::listen(MessageSending::class, fn (MessageSending $event) => $event->message->getTo()[0]->getAddress() === 'owner@platform.test' ? throw new TransportException('no such person') : null);
    watchFor(30, 'worker');
    expect(array_filter(mailsOut(), fn (string $mail): bool => str_contains($mail, 'Daily and hourly work')))->toHaveCount(1);
});

test('during an update nobody is told that the work stands still', function () {
    watchFor();
    $this->app->instance(MaintenanceMode::class, new class implements MaintenanceMode
    {
        public function activate(array $payload): void {}

        public function deactivate(): void {}

        public function active(): bool
        {
            return true;
        }

        public function data(): array
        {
            return [];
        }
    });
    watchFor(60);
    expect(mailsOut())->toBe([])->and(app(ServerWatch::class)->awake())->toBeTrue();
});

test('a developer\'s computer tells nobody', function () {
    app()->detectEnvironment(fn (): string => 'local');
    expect(watchFor(30))->toContain('developer')->and(mailsOut())->toBe([])->and(is_file($this->folder.'/notes.json'))->toBeFalse();
});

test('errors of the software are collected and told once, without anything of a person', function () {
    Route::get('trouble/{student}', fn () => throw new LogicException('Bilal, 0300 1234567'))->middleware('web');
    foreach (['7', '8', '9'] as $student) {
        $this->get("trouble/{$student}")->assertStatus(500);
    }
    $this->get('no-such-page')->assertNotFound();
    $this->post(route('login'), ['email' => 'nobody'])->assertSessionHasErrors();

    expect(app(ServerErrors::class)->lately())->toHaveCount(1)
        ->and(app(ServerErrors::class)->lately()[0])->toMatchArray(['what' => 'LogicException', 'page' => 'trouble/{student}', 'count' => 3]);
    $notes = implode('', array_map(file_get_contents(...), glob($this->folder.'/errors/*.json')));
    expect($notes)->not->toContain('Bilal')->not->toContain('0300');

    watchFor(5, 'scheduler', 'worker');
    expect(mailsOut())->toHaveCount(1)->and(mailsOut()[0])->toContain('The software had errors', 'LogicException', '/trouble/{student}', '3 times')->not->toContain('Bilal')->not->toContain('0300');

    // The same one again is not told at once, but the next day. Another kind waits an hour.
    $this->get('trouble/7');
    Route::get('other', fn () => throw new DomainException('x'))->middleware('web');
    $this->get('other');
    watchFor(30, 'scheduler', 'worker');
    expect(mailsOut())->toHaveCount(1);
    watchFor(40, 'scheduler', 'worker');
    expect(mailsOut())->toHaveCount(2)->and(mailsOut()[1])->toContain('DomainException')->not->toContain('LogicException');
    $this->travel(24)->hours();
    serverAlive();
    app(SiteBackup::class)->place()->failed(false);
    $this->get('trouble/7');
    watchFor();
    expect(mailsOut())->toHaveCount(3)->and(mailsOut()[2])->toContain('LogicException');

    $this->travel(8)->days();
    serverAlive();
    watchFor();
    expect(glob($this->folder.'/errors/*.json'))->toBe([]);
});

test('looking makes no folder', function () {
    expect(app(ServerErrors::class)->lately())->toBe([])
        ->and(app(ServerCheck::class)->all(null, ['errors'])[0]['state'])->toBe('good')
        // Made by root on a server, it would be closed to the website.
        ->and(is_dir($this->folder))->toBeFalse();
});

test('an endless number of different errors does not fill the disk', function () {
    foreach (range(1, 105) as $number) {
        $error = new LogicException('x');
        (new ReflectionProperty(Exception::class, 'line'))->setValue($error, $number);
        (new ReflectionProperty(Exception::class, 'trace'))->setValue($error, []);
        app(ServerErrors::class)->note($error);
    }
    expect(glob($this->folder.'/errors/*.json'))->toHaveCount(100);
});

test('the address for a watcher outside says no when nobody watches inside', function () {
    // Never set up: then only the database counts.
    $this->get('/up')->assertOk();
    watchFor();
    $this->get('/up')->assertOk();
    $this->travel(16)->minutes();
    $this->get('/up')->assertStatus(500);
    expect(app(ServerErrors::class)->lately())->toBe([]);
});

test('only the owner of the platform gets a test email, and only at their own address', function () {
    $this->post(route('platform.server.email'))->assertRedirect(route('login'));
    foreach ([null, 'billing', 'support'] as $role) {
        $person = User::factory()->create();
        $person->forceFill(['platform_role' => $role])->save();
        $this->actingAs($person)->post(route('platform.server.email'))->assertForbidden();
    }

    $this->actingAs($this->owner)->from(route('platform.server'))->followingRedirects()->post(route('platform.server.email'))->assertInertia(fn (Assert $page) => $page->where('testEmail', null)->where('failures', [])->where('errors.message', fn (string $said): bool => str_contains($said, 'MAIL_')));
    expect(mailsOut())->toBe([]);

    // An email that leaves: the way out is one that keeps them for the test.
    config(['mail.default' => 'outside', 'mail.mailers.outside' => ['transport' => 'array']]);
    $this->post(route('platform.server.email'), ['email' => 'stranger@else.test'])->assertSessionHas('success')->assertSessionHasNoErrors();
    expect(mailsOut())->toHaveCount(1)->and(mailsOut()[0])->toStartWith('owner@platform.test | Test:');
    $this->get(route('platform.server'))->assertInertia(fn (Assert $page) => $page->where('testEmail', 'owner@platform.test')->where('flash.success', fn (string $said): bool => str_contains($said, 'owner@platform.test')));
});

test('a test email that fails says so, without the words of the mail server', function () {
    config(['mail.default' => 'outside', 'mail.mailers.outside' => ['transport' => 'array']]);
    Event::listen(MessageSending::class, fn () => throw new TransportException('535 wrong password'));
    $this->actingAs($this->owner)->from(route('platform.server'))->followingRedirects()->post(route('platform.server.email'))
        // Its own list stands beside what was wrong, which a page looks for under "errors".
        ->assertInertia(fn (Assert $page) => $page->where('failures.0.what', 'TransportException')->where('errors.message', 'The email could not be sent. The cause is in the log of the server.'));
});
