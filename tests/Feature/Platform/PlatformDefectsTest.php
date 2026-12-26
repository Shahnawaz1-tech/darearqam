<?php

use App\Models\DemoRequest;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SiteContent;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->platform = User::factory()->create();
    $this->platform->forceFill(['is_platform_admin' => true])->save();
});

test('the only platform administrator cannot delete their account', function () {
    $this->actingAs($this->platform);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('isLastPlatformAdmin', true));

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('tenant');

    expect($this->platform->fresh())->not->toBeNull()->and(Auth::check())->toBeTrue();
    $this->get(route('platform.home'))->assertOk();
});

test('an administrator who cannot sign in does not count as another one', function () {
    User::factory()->create()->forceFill(['is_platform_admin' => true, 'is_active' => false])->save();

    $this->actingAs($this->platform)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('tenant');

    expect($this->platform->fresh())->not->toBeNull();
});

test('a platform administrator can leave when another one stays, and the log says so', function () {
    User::factory()->create()->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($this->platform);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('isLastPlatformAdmin', false));

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors()->assertRedirect('/');

    $this->assertGuest();
    expect($this->platform->fresh())->toBeNull()
        ->and(PlatformAuditLog::query()->sole()->action)->toBe('owner_removed');
});

test('the profile leads everyone to a page they may open', function () {
    $teacher = User::factory()->create();
    Tenant::create(['name' => 'North Madrasa'])->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    foreach ([$this->platform, $teacher] as $user) {
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->followingRedirects()->get(route('dashboard'))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }
});

test('the profile page has no fixed admin address and no invented number', function () {
    $page = (string) file_get_contents(resource_path('js/pages/settings/profile.tsx'));

    expect($page)->not->toContain('/admin/dashboard')->not->toContain('#ADM')->not->toContain('violet');
});

test('handling a demo request is written to the platform log once', function () {
    $request = DemoRequest::query()->create([
        'type' => 'demo', 'madrasa_name' => 'Jamia Arqam', 'contact_name' => 'Umer', 'email' => 'a@example.com', 'phone' => '03001234567', 'city' => 'Karak',
    ]);
    $this->actingAs($this->platform);

    $this->patch(route('platform.demo-requests.update', $request), ['status' => 'resolved'])->assertSessionHasNoErrors();
    $this->patch(route('platform.demo-requests.update', $request), ['status' => 'resolved'])->assertSessionHasNoErrors();

    $log = PlatformAuditLog::query()->sole();
    expect($log->action)->toBe('demo_request_changed')
        ->and($log->actor_id)->toBe($this->platform->id)
        ->and($log->note)->toBe('Jamia Arqam')
        ->and($log->changes)->toBe(['demo_status' => ['new', 'resolved']])
        ->and($request->fresh()->handled_by_id)->toBe($this->platform->id);
});

test('demo requests can be filtered and searched, and the counts stay those of all requests', function () {
    $ask = fn (string $madrasa, string $status, array $change = []) => DemoRequest::query()->create([
        'type' => 'demo', 'madrasa_name' => $madrasa, 'contact_name' => 'Umer', 'email' => 'a@example.com', 'phone' => '03001234567', 'city' => 'Karak', 'status' => $status, ...$change,
    ]);
    $ask('Jamia North', 'new');
    $ask('Jamia South', 'resolved', ['city' => 'Lahore', 'contact_name' => 'Bilal']);
    $ask('Madrasa 100% Online', 'new', ['email' => 'online@example.com']);
    $this->actingAs($this->platform);
    $names = fn (array $filters): array => collect($this->get(route('platform.demo-requests.index', $filters))->assertOk()
        ->assertInertia(fn ($page) => $page->where('counts', ['new' => 2, 'resolved' => 1])->etc())
        ->inertiaProps('requests.data'))->pluck('madrasa_name')->all();

    expect($names([]))->toBe(['Madrasa 100% Online', 'Jamia South', 'Jamia North'])
        ->and($names(['status' => 'resolved']))->toBe(['Jamia South'])
        ->and($names(['search' => 'bilal']))->toBe(['Jamia South'])
        ->and($names(['search' => 'jamia', 'status' => 'new']))->toBe(['Jamia North'])
        ->and($names(['search' => 'online@']))->toBe(['Madrasa 100% Online'])
        // A wildcard is only a character, and an unknown status is no filter.
        ->and($names(['search' => '_amia']))->toBe([])
        ->and($names(['status' => 'anything']))->toHaveCount(3);
});

test('website changes are written to the platform log without a copy of long texts', function () {
    $content = app(SiteContent::class)->all();
    $content['contact_email'] = 'office@example.com';
    $content['contact_phone'] = '03001234567';
    $content['privacy']['en'] = str_repeat('Privacy text. ', 200);
    $this->actingAs($this->platform);

    $this->put(route('platform.site.update'), $content)->assertSessionHasNoErrors();
    $this->put(route('platform.site.update'), $content)->assertSessionHasNoErrors();

    $log = PlatformAuditLog::query()->sole();
    expect($log->action)->toBe('site_changed')
        ->and(array_keys($log->changes))->toEqualCanonicalizing(['contact_email', 'contact_phone', 'privacy.en'])
        ->and($log->changes['contact_email'])->toBe(['', 'office@example.com'])
        ->and(mb_strlen($log->changes['privacy.en'][1]))->toBeLessThan(110);
});
