<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Notice;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Routing\Events\PreparingResponse;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Finder\Finder;

/**
 * A save is answered with a redirect, and its message waits in the session for the page that
 * follows. What the page asks by itself in between (the bell, a search, a photo) must leave it there.
 *
 * As on a server, the session is stored in the database, and a request knows only what is stored.
 */
beforeEach(function () {
    config(['session.driver' => 'database']);
    $this->madrasa = Tenant::create(['name' => 'Message Madrasa']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    app(TenantContext::class)->initialize(new Collection([$this->madrasa]), $this->madrasa);
    $this->session = Str::random(40);
    // Without credentials the calls for JSON would be sent without the cookie, so in another session.
    $this->withCookie(config('session.cookie'), $this->session)->withCredentials()->actingAs($this->owner);
});

function ask(string $method, string $url, array $data = [], array $headers = []): TestResponse
{
    app('session.store')->flush();

    return test()->from('/admin/hifz')->{$method}($url, $data, $headers);
}

function askPage(string $url, array $headers = []): TestResponse
{
    app('session.store')->flush();

    return test()->get($url, $headers);
}

function askJson(string $url): TestResponse
{
    app('session.store')->flush();

    return test()->getJson($url);
}

/** The headers of an Inertia visit that asks only for some of the page. */
function part(string $component, string $only): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => $only];
}

function saveRules(int $excellent, int $good): TestResponse
{
    return ask('patch', '/admin/hifz/settings', ['lines_per_page' => 15, 'sabqi_window_days' => 7, 'grade_thresholds' => ['excellent' => $excellent, 'good' => $good]])
        ->assertRedirect('/admin/hifz');
}

/** The message stands on the next page, and only there. */
function expectMessageOnce(): void
{
    expect(askPage('/admin/hifz')->assertOk()->inertiaProps('flash.success'))->toBe('Hifz settings updated.')
        ->and(askPage('/admin/hifz')->assertOk()->inertiaProps('flash.success'))->toBeNull();
}

test('the reason of a refused save is still on the page when the bell asked in between', function () {
    saveRules(70, 70);
    askJson('/admin/notifications')->assertOk()->assertJsonStructure(['notifications', 'unread_count']);
    askJson('/admin/notifications')->assertOk();

    expect(askPage('/admin/hifz')->assertOk()->inertiaProps('errors'))
        ->toBe(['grade_thresholds.good' => 'The score for Good must be lower than the score for Excellent.'])
        ->and(askPage('/admin/hifz')->assertOk()->inertiaProps('errors'))->toBe([]);
});

test('a request the page makes by itself leaves the message of a save for the page', function (Closure $request) {
    saveRules(90, 70);
    $request->call($this);
    expectMessageOnce();
})->with([
    'nothing' => [fn () => null],
    'the bell' => [fn () => askJson('/admin/notifications')->assertOk()],
    'the bell, one read' => [fn () => ask('postJson', '/admin/notifications/live-notice-1/read')->assertOk()],
    'the bell, all read' => [fn () => ask('postJson', '/admin/notifications/mark-all-read')->assertOk()],
    'the bell, one removed' => [fn () => ask('deleteJson', '/admin/notifications/live-notice-1')->assertOk()],
    'the bell, refused' => [function () {
        $this->actingAs(member($this->madrasa, Tenant::ROLE_STAFF));
        askJson('/admin/notifications')->assertForbidden();
        $this->actingAs($this->owner);
    }],
    'the search in the header' => [fn () => askJson('/admin/search?q=ali&category=all')->assertOk()],
    'the search for a login' => [function () {
        $student = Student::create(['name' => 'Ali', 'status' => 'active']);
        askJson("/admin/students/{$student->id}/logins?type=student&q=ali")->assertOk();
    }],
    'the month of a student' => [function () {
        $student = Student::create(['name' => 'Ali', 'status' => 'active']);
        askJson("/admin/attendance/students/{$student->id}/history?month=2026-12")->assertOk();
    }],
    'a photo' => [function () {
        Storage::fake('private')->put($path = "tenants/{$this->madrasa->id}/students/photos/ali.jpg", 'photo');
        $student = Student::create(['name' => 'Ali', 'status' => 'active', 'photo' => $path]);
        askPage(route('student-files.students.photo', $student))->assertOk();
    }],
    'a photo that is gone' => [fn () => askPage('/student-files/students/999/photo')->assertNotFound()],
    'the live connection' => [function () {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'key', 'broadcasting.connections.reverb.secret' => 'secret', 'broadcasting.connections.reverb.app_id' => '1']);
        Broadcast::channel('App.Models.User.{id}', fn (User $user, string $id): bool => (string) $user->id === $id);
        ask('post', '/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-App.Models.User.{$this->owner->id}"])->assertOk()->assertJsonStructure(['auth']);
    }],
    'a page that refreshes itself' => [fn () => askPage('/admin/hifz', [...part('admin/hifz-report', 'rows'), 'X-Refresh' => '1'])->assertOk()],
]);

test('a page fetched ahead neither uses up the message nor shows it', function () {
    saveRules(90, 70);
    $ahead = askPage('/settings/profile', ['Purpose' => 'prefetch'])->assertOk();

    expect($ahead->inertiaProps('flash.success'))->toBeNull();
    expectMessageOnce();

    // This one changes the session as well: it sends the person to confirm the password first.
    saveRules(90, 70);
    askPage('/settings/two-factor', ['Purpose' => 'prefetch'])->assertRedirect();
    expectMessageOnce();
});

test('an alert that is marked as read stays away, and the message stays', function () {
    $notice = Notice::create(['title' => 'Holiday', 'body' => 'Closed on Friday.', 'published_at' => now(), 'is_published' => true]);
    $alerts = fn (): array => askJson('/admin/notifications')->json('notifications.*.id');
    expect($alerts())->toContain("live-notice-{$notice->id}");

    saveRules(90, 70);
    ask('postJson', "/admin/notifications/live-notice-{$notice->id}/read")->assertOk();

    expect($alerts())->not->toContain("live-notice-{$notice->id}");
    expectMessageOnce();
    expect($alerts())->not->toContain("live-notice-{$notice->id}");
});

test('a save that ends while the bell is still being answered keeps its message', function () {
    askJson('/admin/notifications')->assertOk();
    $saved = false;
    Event::listen(PreparingResponse::class, function () use (&$saved): void {
        if ($saved) {
            return;
        }
        // Another request, which began later and ended first.
        $saved = true;
        $other = new Store(config('session.cookie'), app('session.store')->getHandler(), $this->session, config('session.serialization', 'php'));
        $other->start();
        $other->flash('success', 'Hifz settings updated.');
        $other->save();
    });

    askJson('/admin/notifications')->assertOk();

    expect($saved)->toBeTrue();
    expectMessageOnce();
});

test('the bell keeps the person of an open page signed in, and a page that refreshes itself does not', function () {
    $lastSeen = fn (): int => (int) DB::table('sessions')->where('id', $this->session)->value('last_activity');
    $this->travelTo($start = now()->startOfSecond());
    askJson('/admin/notifications')->assertOk();
    expect($lastSeen())->toBe($start->getTimestamp());

    // Not at every call: each time it is saved is a moment in which it could overwrite something.
    $this->travelTo($start->copy()->addMinute());
    askJson('/admin/notifications')->assertOk();
    expect($lastSeen())->toBe($start->getTimestamp());

    $this->travelTo($later = $start->copy()->addMinutes((int) config('session.lifetime') / 2));
    askPage('/admin/hifz', [...part('admin/hifz-report', 'rows'), 'X-Refresh' => '1'])->assertOk();
    expect($lastSeen())->toBe($start->getTimestamp());
    askJson('/admin/notifications')->assertOk();
    expect($lastSeen())->toBe($later->getTimestamp());
});

test('a page asks again by itself only through useRefresh, which tells the server', function () {
    $direct = collect((new Finder)->files()->in(resource_path('js'))->name(['*.ts', '*.tsx'])->contains('/\busePoll\(/'))
        ->map(fn (SplFileInfo $file): string => $file->getFilename())->values()->all();

    expect($direct)->toBe(['use-refresh.ts']);
});
