<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\HomepageEntry;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Services\AttendanceQrCredentialService;
use App\Services\TenantInvitations;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaHost;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['app.url' => 'https://platform.test', 'madrasa.domain' => 'platform.test', 'madrasa.public_tenant_id' => null]);
    $this->north = Tenant::create(['name' => 'North']);
    $this->south = Tenant::create(['name' => 'South']);
    $this->north->forceFill(['website_enabled' => true])->save();
});

/** Someone of these madrasas, with the password "password". */
function hostPerson(string $role, Tenant ...$madrasas): User
{
    $person = User::factory()->create();
    $person->forceFill(['registration_status' => 'approved'])->save();
    foreach ($madrasas as $madrasa) {
        $madrasa->users()->attach($person->id, ['role' => $role]);
    }

    return $person;
}

function ownDomain(Tenant $madrasa, string $host, bool $verified = true, bool $main = false): TenantDomain
{
    $domain = TenantDomain::create(['tenant_id' => $madrasa->id, 'host' => $host, 'token' => str_repeat('a', 40)]);
    $domain->forceFill(['verified_at' => $verified ? now() : null, 'is_primary' => $main])->save();

    return $domain;
}

function hostStudent(Tenant $madrasa): Student
{
    return PublicTenant::run($madrasa, fn () => Student::create(['name' => "Student of {$madrasa->name}", 'status' => 'active']));
}

test('without a platform domain any host name works as before, and nothing asks for the new table', function () {
    config(['madrasa.domain' => null]);
    Schema::drop('tenant_domains');

    $this->get('http://anything.example/login')->assertOk()->assertInertia(fn (Assert $page) => $page->where('madrasaHost', null));
    $this->get('http://anything.example/m/north')->assertOk();
    expect(PublicTenant::link($this->north, 'apply'))->toEndWith('/m/north/apply')->and(MadrasaHost::of($this->north))->toBeNull();
});

test('a madrasa opens at its name under the platform domain', function () {
    $this->get('https://north.platform.test/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('welcome')->where('locale', 'ur')->where('site.name', 'North')->where('site.base', '/madrasa')
        ->where('madrasaHost.name', 'North')->where('seo.url', 'https://north.platform.test/')->where('seo.image', null));
    $this->get('https://NORTH.platform.test/madrasa/departments')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('site.name', 'North')->where('seo.url', 'https://north.platform.test/madrasa/departments'));

    // The main address stays what it was, and tells search engines where the site lives.
    $this->get('https://platform.test/')->assertInertia(fn (Assert $page) => $page->component('landing')->where('madrasaHost', null));
    $this->get('https://www.platform.test/login')->assertOk();
    $this->get('https://platform.test/m/north')->assertOk()->assertInertia(fn (Assert $page) => $page->where('seo.url', 'https://north.platform.test/'));
});

test('a host name nobody has gets nothing', function (string $host) {
    ownDomain($this->north, 'waiting.example', verified: false);
    foreach (['pending', 'rejected', 'deleted'] as $status) {
        ownDomain(tap(Tenant::create(['name' => ucfirst($status)]), fn (Tenant $madrasa) => $madrasa->forceFill(['status' => $status, 'website_enabled' => true])->save()), "{$status}.example");
    }

    foreach (['/', '/login', '/madrasa', '/m/north', '/register', '/platform', '/sitemap.xml'] as $path) {
        $this->get("https://{$host}{$path}")->assertNotFound();
    }
    $this->post("https://{$host}/login", ['email' => 'a@example.com', 'password' => 'x'])->assertNotFound();
    $this->post("https://{$host}/forgot-password", ['email' => 'a@example.com'])->assertNotFound();
    $this->postJson("https://{$host}/api/offline/sync", [])->assertNotFound();
})->with([
    'nobody.platform.test', 'x.north.platform.test', 'www.north.platform.test', 'other.example', '127.0.0.1', 'platform.test.other.example',
    'waiting.example', 'pending.platform.test', 'rejected.platform.test', 'deleted.platform.test', 'pending.example', 'rejected.example', 'deleted.example',
]);

test('a verified domain opens its madrasa, also with www, and links use it once it is the main one', function () {
    $domain = ownDomain($this->north, 'jamia.example');

    foreach (['jamia.example', 'www.jamia.example'] as $host) {
        $this->get("https://{$host}/")->assertOk()->assertInertia(fn (Assert $page) => $page->where('site.name', 'North')
            ->where('seo.url', 'https://north.platform.test/'));
    }
    expect(PublicTenant::link($this->north, 'apply'))->toBe('https://north.platform.test/madrasa/apply');

    $domain->forceFill(['is_primary' => true])->save();
    $this->get('https://north.platform.test/')->assertInertia(fn (Assert $page) => $page->where('seo.url', 'https://jamia.example/'));
    expect(PublicTenant::link($this->north, 'apply'))->toBe('https://jamia.example/madrasa/apply')
        ->and(MadrasaHost::url($this->south, 'register'))->toBe('https://south.platform.test/register');

    // A name with www. of its own can belong to someone else.
    ownDomain($this->south, 'www.jamia.example');
    expect(MadrasaHost::find('www.jamia.example')?->id)->toBe($this->south->id)
        ->and(MadrasaHost::find('jamia.example')?->id)->toBe($this->north->id);
});

test('a closed website sends people to the sign-in page, never to another madrasa', function () {
    config(['madrasa.public_tenant_id' => $this->north->id]);

    $this->get('https://south.platform.test/')->assertRedirect('https://south.platform.test/login');
    $this->get('https://south.platform.test/madrasa')->assertRedirect('https://south.platform.test/login');
    $this->get('https://south.platform.test/login')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('madrasaHost.name', 'South')->where('madrasaHost.website', false));
    foreach (['/madrasa/departments', '/madrasa/apply', '/madrasa/page/about', '/madrasa/search?q=ab'] as $path) {
        $this->get("https://south.platform.test{$path}")->assertNotFound();
    }
    $this->post('https://south.platform.test/contact', ['name' => 'A', 'phone' => '1', 'topic' => 'x', 'message' => 'y'])->assertSessionHas('contact_error');

    // Its owner may look at it before it is open.
    $this->actingAs(hostPerson(Tenant::ROLE_OWNER, $this->south))->get('https://south.platform.test/?preview=1')
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('site.name', 'South')->where('site.preview', true));
});

test('the website at one address shows only that madrasa', function () {
    $entry = fn (Tenant $madrasa) => PublicTenant::run($madrasa, fn () => HomepageEntry::create([
        'type' => 'department', 'title' => ['ur' => '', 'en' => "Hifz {$madrasa->name}", 'ar' => ''], 'is_published' => true,
    ]));
    [$mine, $foreign] = [$entry($this->north), $entry($this->south)];

    $this->get('https://north.platform.test/madrasa/departments')->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.id', $mine->id));
    $this->get("https://north.platform.test/madrasa/departments/{$foreign->id}")->assertNotFound();

    $map = $this->get('https://north.platform.test/sitemap.xml')->assertOk()->getContent();
    expect($map)->toContain('https://north.platform.test/madrasa/departments')->not->toContain('South')->not->toContain('/software')->not->toContain('/m/');
    expect($this->get('https://platform.test/sitemap.xml')->getContent())->not->toContain('north');
    $this->get('https://north.platform.test/robots.txt')->assertSee('Sitemap: https://north.platform.test/sitemap.xml');
});

test('only the people of a madrasa sign in at its address', function () {
    $mine = hostPerson(Tenant::ROLE_ADMIN, $this->north);
    $other = hostPerson(Tenant::ROLE_ADMIN, $this->south);
    $boss = tap(User::factory()->create())->forceFill(['is_platform_admin' => true]);
    $boss->save();
    $signIn = fn (User $person, string $password = 'password', string $host = 'north.platform.test') => $this
        ->from("https://{$host}/login")->post("https://{$host}/login", ['email' => $person->email, 'password' => $password]);
    $refused = 'This login does not belong to this madrasa. Sign in at the address of your own madrasa.';

    foreach ([$other, $boss] as $stranger) {
        $signIn($stranger)->assertSessionHasErrors(['email' => $refused]);
        $this->assertGuest();
        // With a wrong password it is the usual answer, so nobody learns who has an account.
        $signIn($stranger, 'wrong')->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest();
        $this->flushSession();
    }

    $signIn($mine)->assertSessionHasNoErrors()->assertRedirect('https://north.platform.test/dashboard');
    $this->assertAuthenticatedAs($mine);
    auth()->logout();
    $this->flushSession();

    // At the main address everyone signs in, as before.
    $signIn($other, host: 'platform.test')->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($other);
});

test('someone invited by the madrasa can sign in there to accept', function () {
    $guest = hostPerson(Tenant::ROLE_STAFF, $this->south);
    app(TenantInvitations::class)->invite($this->north, $guest, Tenant::ROLE_STAFF, hostPerson(Tenant::ROLE_OWNER, $this->north));

    $this->post('https://north.platform.test/login', ['email' => $guest->email, 'password' => 'password'])->assertRedirect(route('invitations.index'));
    $this->assertAuthenticatedAs($guest);
});

test('at one address there is only that madrasa, whatever was chosen before', function () {
    $both = hostPerson(Tenant::ROLE_ADMIN, $this->south, $this->north);
    $this->actingAs($both)->withSession(['current_tenant_id' => $this->south->id]);

    $this->get('https://north.platform.test/admin/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('tenancy.current.id', $this->north->id)->has('tenancy.tenants', 1));
    $this->post("https://north.platform.test/tenants/{$this->south->id}/switch")->assertNotFound();

    // The choice at the main address is untouched.
    $this->get('https://platform.test/admin/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('tenancy.current.id', $this->south->id)->has('tenancy.tenants', 2));
});

test('a session carried to another madrasa opens nothing there', function () {
    $student = hostStudent($this->north);
    $this->actingAs(hostPerson(Tenant::ROLE_OWNER, $this->south));

    $this->get('https://north.platform.test/admin/dashboard')->assertForbidden();
    $this->get('https://north.platform.test/admin/students')->assertForbidden();
    $this->get("https://north.platform.test/admin/students/{$student->id}")->assertNotFound();
    $this->get('https://north.platform.test/settings/profile')->assertOk()->assertInertia(fn (Assert $page) => $page->where('tenancy.current', null)->has('tenancy.tenants', 0));
});

test('platform pages are only at the main address', function () {
    $boss = tap(User::factory()->create())->forceFill(['is_platform_admin' => true]);
    $boss->save();
    $this->actingAs($boss);

    foreach (['/platform', '/platform/madrasas?search=x', '/software', '/privacy', '/m/south'] as $path) {
        $this->get("https://north.platform.test{$path}")->assertRedirect("https://platform.test{$path}");
    }
    $this->post('https://north.platform.test/platform/madrasas', ['name' => 'X'])->assertNotFound();
    $this->patch("https://north.platform.test/platform/madrasas/{$this->south->id}/status", ['action' => 'suspend', 'reason' => 'no'])->assertNotFound();
    expect($this->south->fresh()->status)->toBe(Tenant::STATUS_ACTIVE);

    // Inside the app the browser has to leave the page, not load it in place.
    $this->get('https://north.platform.test/platform', ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://platform.test/platform');
    $this->get('https://platform.test/platform')->assertOk();
});

test('a registration at a madrasa address is for that madrasa', function () {
    $this->get('https://north.platform.test/register?madrasa=south')->assertInertia(fn (Assert $page) => $page->where('madrasa.name', 'North'));
    $this->post('https://north.platform.test/register', [
        'name' => 'New Teacher', 'email' => 'new@example.com', 'account_type' => 'teacher', 'madrasa_code' => 'south',
        'password' => 'Long!Password99', 'password_confirmation' => 'Long!Password99',
    ])->assertSessionHasNoErrors();

    expect((int) User::query()->where('email', 'new@example.com')->value('registration_tenant_id'))->toBe($this->north->id);
});

test('a madrasa address answers only for its own papers, and printed codes keep the lasting address', function () {
    $student = hostStudent($this->south);
    $token = str_repeat('b', 64);
    PublicTenant::run($this->south, fn () => StudentCertificate::create([
        'student_id' => $student->id, 'type' => 'character', 'certificate_number' => 'S-1', 'title' => 'Character', 'content' => 'Good', 'issue_date' => now(), 'verification_token' => $token,
    ]));
    $cards = app(AttendanceQrCredentialService::class);
    $card = $cards->token($cards->issue($this->south->id, 'student', $student->id));

    foreach (["/documents/verify-certificate/{$token}", "/verify/id-card/{$card}"] as $path) {
        $this->get("https://north.platform.test{$path}")->assertNotFound()->assertDontSee('Student of South');
        $this->get("https://south.platform.test{$path}")->assertOk();
        $this->get("https://platform.test{$path}")->assertOk();
    }

    expect(MadrasaHost::lastingRoute('documents.verify-id-card', ['token' => 'abc']))->toStartWith('https://platform.test/');
    request()->attributes->set('madrasa_host', $this->south);
    expect(MadrasaHost::lastingRoute('documents.verify-id-card', ['token' => 'abc']))->toBe('https://platform.test/verify/id-card/abc');
});

test('an owner who changes the name of the address is taken to the new one', function () {
    $this->actingAs(hostPerson(Tenant::ROLE_OWNER, $this->north));
    $save = fn (string $slug, string $host) => $this->from("https://{$host}/admin/homepage")
        ->put("https://{$host}/admin/homepage/website", ['enabled' => true, 'slug' => $slug]);

    $save('north', 'north.platform.test')->assertRedirect('https://north.platform.test/admin/homepage');
    $save('jamia-north', 'north.platform.test')->assertRedirect('https://jamia-north.platform.test/admin/homepage');
    $this->get('https://north.platform.test/')->assertNotFound();
    $save('north-two', 'platform.test')->assertRedirect('https://platform.test/admin/homepage');
    $this->get('https://platform.test/admin/homepage')->assertInertia(fn (Assert $page) => $page
        ->where('website.url', 'https://north-two.platform.test/')->where('website.base', '')->where('website.ending', '.platform.test'));
});

test('a suspended madrasa stays closed at its own address', function () {
    $admin = hostPerson(Tenant::ROLE_ADMIN, $this->north);
    $this->north->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();

    $this->get('https://north.platform.test/')->assertRedirect('https://north.platform.test/login');
    $this->actingAs($admin)->get('https://north.platform.test/admin/dashboard')->assertRedirect(route('madrasa.closed'));
});

test('the installed app carries the name of the madrasa', function () {
    $this->get('https://north.platform.test/app.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('name', 'North')->assertJsonPath('start_url', '/dashboard')->assertJsonPath('icons.0.src', '/images/madrasa.svg');
    $this->get('https://platform.test/app.webmanifest')->assertNotFound();
    $this->get('https://north.platform.test/login')->assertSee('/app.webmanifest', false)->assertSee('<title inertia>North</title>', false);
    $this->get('https://platform.test/login')->assertSee('/manifest.webmanifest', false);
});

test('the madrasa of the main address needs no other, until it has a domain', function () {
    config(['madrasa.public_tenant_id' => $this->north->id]);
    expect(MadrasaHost::of($this->north))->toBeNull()->and(PublicTenant::canonicalPath($this->north))->toBe('/');
    $this->get('https://platform.test/')->assertInertia(fn (Assert $page) => $page->component('welcome')->where('seo.url', 'https://platform.test/'));

    ownDomain($this->north, 'jamia.example', main: true);
    $this->get('https://platform.test/')->assertInertia(fn (Assert $page) => $page->where('seo.url', 'https://jamia.example/'));
});
