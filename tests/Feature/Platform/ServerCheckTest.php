<?php

use App\Jobs\ServerBeat;
use App\Models\User;
use App\Services\ServerCheck;
use App\Services\SiteBackup;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('private');
    $this->owner = User::factory()->create();
    $this->owner->forceFill(['is_platform_admin' => true, 'registration_status' => 'approved'])->save();
});

afterEach(fn () => Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR));

/** State and text of one point, as the page shows it. */
function serverPoint(string $key, ?Request $request = null): array
{
    $item = collect(app(ServerCheck::class)->all($request))->firstWhere('key', $key);

    return $item === null ? [] : [$item['state'], $item['text']];
}

/** Where server:watch writes its notes; the tests of every other file have none. */
function watchFolder(array $notes = []): string
{
    $folder = Storage::disk('private')->path('watch');
    @mkdir($folder, 0700, true);
    config(['watch.folder' => $folder]);
    file_put_contents("{$folder}/notes.json", json_encode($notes));

    return $folder;
}

/** A server set up as docs/DEPLOYMENT_GUIDE.md says. */
function readyServer(): void
{
    app()->detectEnvironment(fn (): string => 'production');
    config(['app.debug' => false, 'app.url' => 'https://madrasa.example', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.madrasa.example', 'mail.mailers.smtp.scheme' => null, 'mail.from.address' => 'office@madrasa.example', 'queue.default' => 'database', 'security.content_policy' => 'on', 'filesystems.links' => []]);
    ServerCheck::beat(ServerCheck::SCHEDULER);
    ServerCheck::beat(ServerCheck::WORKER);
    watchFolder(['ran_at' => now()->getTimestamp()]);
    $place = app(SiteBackup::class)->place();
    if ($place->names() === []) {
        $place->begin($name = now()->format('Ymd-His'));
        $place->finish($name, ['databases' => [], 'files' => $place->listFiles($name, [])]);
    }
}

test('only the owner of the platform opens the page', function () {
    $this->get(route('platform.server'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('platform.server'))->assertForbidden();
    foreach (['billing', 'support'] as $role) {
        $person = User::factory()->create();
        $person->forceFill(['platform_role' => $role])->save();
        $this->actingAs($person)->get(route('platform.server'))->assertForbidden();
    }

    $this->actingAs($this->owner)->get(route('platform.server'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/server')->where('rehearsal', false)
            ->has('items', 19)->has('items.0', fn (Assert $item) => $item->hasAll(['group', 'key', 'state', 'title', 'text'])));
});

test('settings meant for a developer are pointed out', function () {
    config(['app.debug' => true]);
    expect(serverPoint('mode'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('APP_DEBUG=false'));
    config(['app.debug' => false]);
    expect(serverPoint('mode')[1])->toContain('APP_ENV=production');
    readyServer();
    expect(serverPoint('mode')[0])->toBe('look')->and(serverPoint('mode')[1])->toContain('php artisan optimize');
});

test('an address that was never filled in, and plain http, are pointed out', function () {
    config(['app.url' => 'http://localhost']);
    expect(serverPoint('address')[0])->toBe('bad')->and(serverPoint('https')[0])->toBe('bad');

    config(['app.url' => 'https://madrasa.example']);
    expect(serverPoint('address')[0])->toBe('good')->and(serverPoint('https')[0])->toBe('good')
        ->and(serverPoint('https', Request::create('http://madrasa.example/platform/server'))[0])->toBe('bad')
        ->and(serverPoint('https', Request::create('https://madrasa.example/platform/server'))[0])->toBe('good');
});

test('a proxy the software was not told about is found, because it makes everyone one visitor', function () {
    $through = fn (): Request => Request::create('http://madrasa.example/platform/server', server: ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https']);
    config(['app.url' => 'https://madrasa.example']);
    expect(serverPoint('proxy', $through()))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('TRUSTED_PROXIES'))
        ->and(serverPoint('https', $through())[1])->toContain('proxy')
        ->and(serverPoint('proxy'))->toBe([]);

    Request::setTrustedProxies(['10.0.0.2'], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    expect(serverPoint('proxy', $through()))->sequence(fn ($state) => $state->toBe('good'), fn ($text) => $text->toContain('203.0.113.9'))
        ->and(serverPoint('https', $through())[0])->toBe('good');

    config(['trustedproxy.proxies' => '*']);
    expect(serverPoint('proxy', $through())[0])->toBe('look');
});

test('demo logins that work are found until they are switched off', function () {
    expect(serverPoint('demo')[0])->toBe('good');
    $demo = User::factory()->create(['email' => 'admin@darearqam.test']);
    expect(serverPoint('demo'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('1'));
    $demo->forceFill(['is_active' => false])->save();
    expect(serverPoint('demo')[0])->toBe('good');
});

test('the scheduler and the worker are missed as soon as they fall silent', function () {
    config(['queue.default' => 'database']);
    expect(serverPoint('scheduler')[0])->toBe('bad')->and(serverPoint('scheduler')[1])->toContain('Not seen yet', 'schedule:run')
        ->and(serverPoint('worker')[0])->toBe('bad');

    // The schedule itself leaves the first sign, and a worker the second.
    Artisan::call('schedule:list');
    collect(app(Schedule::class)->events())->firstWhere('description', 'server-beat')->run(app());
    (new ServerBeat)->handle();
    expect(serverPoint('scheduler')[0])->toBe('good')->and(serverPoint('worker')[0])->toBe('good');

    $this->travel(6)->minutes();
    expect(serverPoint('scheduler')[0])->toBe('bad')->and(serverPoint('scheduler')[1])->toContain('Last seen')->and(serverPoint('worker')[0])->toBe('good');
    $this->travel(20)->minutes();
    expect(serverPoint('worker')[0])->toBe('bad');

    // Redis gives a number back as text.
    Cache::forever('server-beat.worker', (string) now()->getTimestamp());
    expect(serverPoint('worker')[0])->toBe('good');
});

test('without a worker the signs of life do not pile up', function () {
    config(['queue.default' => 'database']);
    foreach (range(1, 3) as $ignored) {
        ServerBeat::dispatch();
    }

    expect(DB::table('jobs')->count())->toBe(1)->and(serverPoint('worker')[1])->toContain('1', 'queue:work');
});

test('work that failed and emails that never leave are pointed out', function () {
    expect(serverPoint('failed')[0])->toBe('good')->and(serverPoint('email')[0])->toBe('bad');
    DB::table('failed_jobs')->insert(['uuid' => 'x', 'connection' => 'database', 'queue' => 'default', 'payload' => '{"secret":"abc123"}', 'exception' => 'Trouble abc123', 'failed_at' => now()]);
    expect(serverPoint('failed'))->sequence(fn ($state) => $state->toBe('look'), fn ($text) => $text->toContain('queue:failed')->not->toContain('abc123'));

    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.madrasa.example', 'mail.mailers.smtp.scheme' => null, 'mail.from.address' => 'hello@example.com']);
    expect(serverPoint('email')[0])->toBe('bad');
    config(['mail.from.address' => 'office@madrasa.example']);
    expect(serverPoint('email')[0])->toBe('good');

    // This stood in .env.example: the mail library knows no such word, and every email failed.
    config(['mail.mailers.smtp.scheme' => 'tls']);
    expect(serverPoint('email'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('MAIL_SCHEME'));
    config(['mail.mailers.smtp.scheme' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.com']);
    expect(serverPoint('email')[0])->toBe('bad');
});

test('it only says that owners are told when that is so', function () {
    expect(serverPoint('watch'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('Not seen yet', 'server:watch'));
    readyServer();
    expect(serverPoint('watch')[0])->toBe('good');
    config(['mail.default' => 'log']);
    expect(serverPoint('watch'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('no email leaves'));
    config(['mail.default' => 'smtp']);
    $this->travel(16)->minutes();
    expect(serverPoint('watch'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('Last seen'));
});

test('an update of the database that was not run is found', function () {
    expect(serverPoint('database')[0])->toBe(DB::connection()->getDriverName() === 'sqlite' ? 'look' : 'good');
    DB::table('migrations')->where('migration', '2028_01_11_000001_add_online_payments')->delete();
    expect(serverPoint('database'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('1', 'php artisan migrate'));
});

test('pictures that nobody can see are pointed out', function () {
    config(['filesystems.links' => [public_path('no-such-link') => storage_path('app/public')]]);
    expect(serverPoint('files'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('php artisan storage:link'));

    config(['filesystems.links' => [public_path() => storage_path('app/public')]]);
    expect(serverPoint('files')[0])->toBe('good');
});

test('a part of PHP that is not there is named', function () {
    expect(serverPoint('php')[0])->toBe('good');

    $without = fn (string ...$parts) => $this->partialMock(ServerCheck::class, fn ($check) => $check->shouldAllowMockingProtectedMethods()
        ->shouldReceive('hasPart')->andReturnUsing(fn (string $part): bool => ! in_array($part, $parts, true)));

    $without('intl');
    expect(serverPoint('php'))->sequence(fn ($state) => $state->toBe('look'), fn ($text) => $text->toContain('intl')->not->toContain('gd'));
    $without('gd', 'intl');
    expect(serverPoint('php'))->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('gd, intl'));
});

test('a check that breaks says so and leaves the others standing', function () {
    config(['queue.default' => 'nowhere']);
    expect(serverPoint('worker')[0])->toBe('bad')->and(serverPoint('worker')[1])->toContain('could not be checked')
        ->and(app(ServerCheck::class)->all())->toHaveCount(17);
});

test('nothing it says holds a password or a key', function () {
    config(['app.key' => 'base64:SECRETKEY', 'database.connections.mysql.password' => 'SECRETDB', 'mail.mailers.smtp.password' => 'SECRETMAIL', 'mail.default' => 'smtp']);
    expect(json_encode(app(ServerCheck::class)->all(Request::create('/'))))->not->toContain('SECRET');
});

test('the owner reads on the overview how much must be put right, and nobody else does', function () {
    $this->actingAs($this->owner)->get(route('platform.home'))
        ->assertInertia(fn (Assert $page) => $page->where('serverProblems', fn (int $count): bool => $count > 0));

    readyServer();
    $this->get('https://madrasa.example/platform')->assertInertia(fn (Assert $page) => $page->where('serverProblems', 0));

    app()->detectEnvironment(fn (): string => 'local');
    config(['app.debug' => true]);
    $this->get('https://madrasa.example/platform')->assertInertia(fn (Assert $page) => $page->where('serverProblems', 0));
});

test('the command says the same and fails while something must be put right', function () {
    config(['app.debug' => false]);
    $this->artisan('server:check')->expectsOutputToContain('APP_ENV=production')->assertFailed();
    readyServer();
    $this->artisan('server:check')->expectsOutputToContain('Nothing stands in the way.')->assertSuccessful();
});

test('the page speaks the language of the reader', function (string $locale, string $title) {
    $this->owner->forceFill(['locale' => $locale])->save();
    $this->actingAs($this->owner)->get(route('platform.server'))->assertInertia(fn (Assert $page) => $page->where('items.1.title', $title));
})->with([['ur', 'ویب ایڈریس'], ['ar', 'عنوان الموقع']]);
