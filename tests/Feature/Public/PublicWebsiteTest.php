<?php

use App\Models\DemoRequest;
use App\Models\SiteSetting;
use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function demoPayload(array $overrides = []): array
{
    return [
        'type' => 'demo',
        'madrasa_name' => 'Example Madrasa',
        'contact_name' => 'Test Person',
        'email' => 'person@example.test',
        'phone' => '+92 300 0000000',
        'city' => 'Peshawar',
        'branches' => 2,
        'message' => 'Please show us attendance.',
        ...$overrides,
    ];
}

function platformAdmin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_platform_admin' => true])->save();

    return $user;
}

/** The settings form sends every field. */
function sitePayload(array $overrides = []): array
{
    $empty = ['en' => '', 'ur' => '', 'ar' => ''];
    $texts = ['hero_title', 'hero_subtitle', 'primary_cta', 'secondary_cta', 'announcement', 'contact_address', 'footer_text', 'privacy', 'terms'];

    return [
        ...array_fill_keys($texts, $empty),
        'announcement_enabled' => false,
        'contact_email' => '',
        'contact_phone' => '',
        'features' => array_map(fn (string $key): array => ['key' => $key, 'visible' => true], config('site.features')),
        ...$overrides,
    ];
}

test('the product page renders with server-side metadata and no invented contact details', function () {
    config(['madrasa.public_tenant_id' => null, 'app.url' => 'https://example.test']);

    $this->get('/')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://example.test/">', false)
        ->assertSee('og:title', false)
        ->assertDontSee('noindex', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('landing')
            ->where('hasSchoolWebsite', false)
            ->where('site.contact_email', '')
            ->where('site.contact_phone', '')
            ->has('site.features', count(config('site.features'))));
});

test('authentication pages are not indexed', function () {
    foreach (['login', 'register', 'password.request'] as $name) {
        $this->get(route($name))->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }
});

test('a signed in user visiting the product page goes to the dashboard', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard'));
});

test('robots and sitemap list only public pages', function () {
    config(['madrasa.public_tenant_id' => null, 'app.url' => 'https://example.test']);

    $this->get('/robots.txt')->assertOk()
        ->assertSee('Disallow: /admin')
        ->assertSee('Disallow: /platform')
        ->assertSee('Sitemap: https://example.test/sitemap.xml');

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>https://example.test/</loc>', false)
        ->assertDontSee('/madrasa<', false)
        ->assertDontSee('/privacy', false);
});

test('legal pages exist only once approved text has been entered', function () {
    $this->get('/privacy')->assertNotFound();
    $this->get('/terms')->assertNotFound();

    SiteSetting::query()->create(['key' => 'public_site', 'value' => ['privacy' => ['en' => 'Approved privacy text.']]]);

    $this->get('/privacy')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('legal')
        ->where('site.privacy.en', 'Approved privacy text.'));
    $this->get('/terms')->assertNotFound();
});

test('a valid demo request is saved once even when submitted twice', function () {
    $this->from('/')->post(route('demo-requests.store'), demoPayload())
        ->assertRedirect('/')->assertSessionHas('demo_success');
    $this->from('/')->post(route('demo-requests.store'), demoPayload())
        ->assertSessionHas('demo_success');

    expect(DemoRequest::query()->count())->toBe(1);
    expect(DemoRequest::query()->first())->status->toBe('new')->branches->toBe(2);
});

test('invalid demo requests are rejected and nothing is saved', function () {
    $this->from('/')->post(route('demo-requests.store'), demoPayload([
        'type' => 'other', 'madrasa_name' => '', 'email' => 'not-an-email', 'phone' => 'call me', 'branches' => 0,
    ]))->assertSessionHasErrors(['type', 'madrasa_name', 'email', 'phone', 'branches']);

    expect(DemoRequest::query()->count())->toBe(0);
});

test('a filled honeypot looks successful but stores nothing', function () {
    $this->from('/')->post(route('demo-requests.store'), demoPayload(['website' => 'https://spam.test']))
        ->assertSessionHas('demo_success');

    expect(DemoRequest::query()->count())->toBe(0);
});

test('demo requests are rate limited, with a form error for Inertia visitors', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('demo-requests.store'), demoPayload(['madrasa_name' => "Madrasa {$attempt}"]));
    }

    $this->post(route('demo-requests.store'), demoPayload())->assertTooManyRequests();
    $this->from('/')->post(route('demo-requests.store'), demoPayload(), ['X-Inertia' => 'true'])
        ->assertRedirect('/')->assertSessionHasErrors('form');

    expect(DemoRequest::query()->count())->toBe(5);
});

test('guests and madrasa owners cannot reach platform screens', function () {
    $this->get(route('platform.demo-requests.index'))->assertRedirect(route('login'));

    $owner = User::factory()->create();
    Tenant::create(['name' => 'A'])->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);
    $demo = DemoRequest::query()->create(demoPayload());

    $this->actingAs($owner);
    $this->get(route('platform.demo-requests.index'))->assertForbidden();
    $this->patch(route('platform.demo-requests.update', $demo), ['status' => 'resolved'])->assertForbidden();
    $this->get(route('platform.site.edit'))->assertForbidden();
    $this->put(route('platform.site.update'), sitePayload())->assertForbidden();

    expect($demo->refresh()->status)->toBe('new');
    expect(SiteSetting::query()->count())->toBe(0);
});

test('a platform admin without a madrasa can review demo requests', function () {
    $admin = platformAdmin();
    $demo = DemoRequest::query()->create(demoPayload());

    $this->actingAs($admin)->get(route('platform.demo-requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/demo-requests')
            ->where('requests.total', 1)
            ->where('auth.can', ['platform.view' => true, 'platform.manage' => true, 'platform.money' => true, 'platform.help' => true]));

    $this->patch(route('platform.demo-requests.update', $demo), ['status' => 'resolved']);

    expect($demo->refresh())->status->toBe('resolved')->handled_by_id->toBe($admin->id);
});

test('a platform admin can edit public content and hide or reorder modules', function () {
    $features = array_reverse(sitePayload()['features']);
    $features[0]['visible'] = false;

    $this->actingAs(platformAdmin())->put(route('platform.site.update'), sitePayload([
        'hero_title' => ['en' => 'New heading', 'ur' => '', 'ar' => ''],
        'contact_email' => 'sales@example.test',
        'features' => $features,
    ]))->assertSessionHasNoErrors();

    auth()->logout();

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('site.hero_title.en', 'New heading')
        ->where('site.contact_email', 'sales@example.test')
        ->where('site.features.0.key', $features[0]['key'])
        ->where('site.features.0.visible', false));
});

test('site settings reject unknown modules and invalid values', function () {
    $this->actingAs(platformAdmin())->put(route('platform.site.update'), sitePayload([
        'contact_email' => 'nope',
        'features' => [['key' => 'payroll', 'visible' => true]],
    ]))->assertSessionHasErrors(['contact_email', 'features.0.key']);
});
