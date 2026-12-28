<?php

use App\Models\ContactInquiry;
use App\Models\HomepageEntry;
use App\Models\Notice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PrayerTimes;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->tenant = Tenant::create(['name' => 'Public Madrasa']);
    $this->other = Tenant::create(['name' => 'Other Madrasa']);
    config(['madrasa.public_tenant_id' => $this->tenant->id, 'app.url' => 'https://example.test']);
});

function memberOf(Tenant $tenant, string $role): User
{
    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['role' => $role]);

    return $user;
}

function entry(Tenant $tenant, string $type, array $attributes = []): HomepageEntry
{
    return PublicTenant::run($tenant, fn () => HomepageEntry::create([
        'type' => $type,
        'title' => ['ur' => 'عنوان', 'en' => "Title {$type}", 'ar' => ''],
        'is_published' => true,
        ...$attributes,
    ]));
}

/** Keys of the homepage sections that were sent to the browser. */
function sectionKeys($test): array
{
    return array_column($test->get('/madrasa')->assertOk()->viewData('page')['props']['sections'], 'key');
}

test('an empty website renders in Urdu and hides sections that have no content', function () {
    $response = $this->get('/madrasa')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('welcome')->where('locale', 'ur')->where('direction', 'rtl')->where('site.name', 'Public Madrasa'));

    expect(array_column($response->viewData('page')['props']['sections'], 'key'))->toBe(['hero', 'results', 'achievers', 'contact']);
});

test('the chosen language persists and switches direction', function (string $locale, string $direction) {
    $this->post(route('locale.update'), ['locale' => $locale]);

    $this->get('/madrasa/page/about')->assertInertia(fn (Assert $page) => $page->where('locale', $locale)->where('direction', $direction));
})->with([['en', 'ltr'], ['ar', 'rtl'], ['ur', 'rtl']]);

test('only published content of the public madrasa is shown', function () {
    entry($this->tenant, 'department');
    $draft = entry($this->tenant, 'department', ['is_published' => false]);
    $scheduled = entry($this->tenant, 'article', ['published_at' => now()->addDay()]);
    $foreign = entry($this->other, 'department');

    expect(sectionKeys($this))->toContain('departments')->not->toContain('articles');
    $this->get('/madrasa/departments')->assertInertia(fn (Assert $page) => $page->has('items.data', 1));
    $this->get("/madrasa/departments/{$draft->id}")->assertNotFound();
    $this->get("/madrasa/articles/{$scheduled->id}")->assertNotFound();
    $this->get("/madrasa/departments/{$foreign->id}")->assertNotFound();
});

test('search finds Urdu and English text and lists paginate', function () {
    foreach (range(1, 13) as $i) {
        entry($this->tenant, 'article', ['title' => ['ur' => "مضمون {$i}", 'en' => "Paper {$i}"], 'category' => 'fiqh']);
    }
    entry($this->tenant, 'article', ['title' => ['ur' => 'حدیث کی اہمیت', 'en' => 'Importance of Hadith'], 'category' => 'hadith']);

    $this->get('/madrasa/articles')->assertInertia(fn (Assert $page) => $page->has('items.data', 12)->where('items.last_page', 2));
    $this->get('/madrasa/articles?category=hadith')->assertInertia(fn (Assert $page) => $page->has('items.data', 1));
    $this->get('/madrasa/articles?q='.urlencode('حدیث'))->assertInertia(fn (Assert $page) => $page->has('items.data', 1));
    $this->get('/madrasa/search?q=Hadith')->assertInertia(fn (Assert $page) => $page->has('results.articles', 1));
    $this->get('/madrasa/search?q=%25%25')->assertOk();
});

test('owners can manage content and it appears on the website', function () {
    $owner = memberOf($this->tenant, Tenant::ROLE_OWNER);

    $this->actingAs($owner)->post('/admin/homepage/entries/slide', [
        'title' => ['ur' => 'خوش آمدید', 'en' => '', 'ar' => ''],
        'image' => UploadedFile::fake()->image('campus.jpg', 2400, 1200),
        'url' => '/madrasa/page/about',
        'is_published' => '1',
    ])->assertSessionHasNoErrors();

    $slide = PublicTenant::run($this->tenant, fn () => HomepageEntry::firstOrFail());
    expect($slide->image_path)->toStartWith("tenants/{$this->tenant->id}/website/")->toEndWith('.webp');
    Storage::disk('public')->assertExists($slide->image_path);

    $this->actingAs($owner)->post('/admin/homepage/entries/news', [
        'title' => ['en' => 'Admissions open'], 'category' => 'admission', 'is_published' => '1',
    ])->assertSessionHasNoErrors();
    expect(PublicTenant::run($this->tenant, fn () => Notice::firstOrFail()->type))->toBe('admission');

    $this->actingAs($owner)->get('/admin/homepage?tab=slide')->assertOk();
    $this->actingAs($owner)->get('/madrasa?preview=1')->assertOk()->assertInertia(fn (Assert $page) => $page->component('welcome'));
    // The website's own address is for everyone; only "/" leads signed-in people to the dashboard.
    $this->actingAs($owner)->get('/madrasa')->assertOk()->assertInertia(fn (Assert $page) => $page->component('welcome'));
    $this->actingAs($owner)->get('/')->assertRedirect(route('dashboard'));

    $this->actingAs($owner)->delete("/admin/homepage/entries/slide/{$slide->id}")->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($slide->image_path);
});

test('only owners and admins of the same madrasa can manage content', function () {
    $record = entry($this->tenant, 'department');

    $this->get('/admin/homepage')->assertRedirect(route('login'));

    foreach ([Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] as $role) {
        $user = memberOf($this->tenant, $role);
        $this->actingAs($user)->get('/admin/homepage')->assertForbidden();
        $this->actingAs($user)->delete("/admin/homepage/entries/department/{$record->id}")->assertForbidden();
        $this->actingAs($user)->put('/admin/homepage/settings', [])->assertForbidden();
    }

    $outsider = memberOf($this->other, Tenant::ROLE_OWNER);
    $this->actingAs($outsider)->delete("/admin/homepage/entries/department/{$record->id}")->assertNotFound();
    $this->actingAs($outsider)->post("/admin/homepage/entries/department/{$record->id}", ['title' => ['en' => 'Hijack']])->assertNotFound();

    expect(PublicTenant::run($this->tenant, fn () => HomepageEntry::firstOrFail()->title['en']))->toBe('Title department');
});

test('unsafe links, bad uploads and unapproved answers are rejected', function () {
    $owner = memberOf($this->tenant, Tenant::ROLE_OWNER);

    foreach (['javascript:alert(1)', '//evil.test', '/\\evil.test', 'data:text/html,x'] as $url) {
        $this->actingAs($owner)->post('/admin/homepage/entries/service', ['title' => ['en' => 'X'], 'url' => $url])->assertSessionHasErrors('url');
    }

    $this->actingAs($owner)->post('/admin/homepage/entries/book', [
        'title' => ['en' => 'Book'], 'file' => UploadedFile::fake()->create('shell.php', 10, 'text/x-php'),
    ])->assertSessionHasErrors('file');

    $this->actingAs($owner)->post('/admin/homepage/entries/question', [
        'title' => ['en' => 'Question?'], 'is_published' => '1',
    ])->assertSessionHasErrors(['approved_by', 'body.ur']);
});

test('book files are served only with the matching permission', function () {
    Storage::disk('local')->put('tenants/1/library/a.pdf', '%PDF-1.4');
    $book = entry($this->tenant, 'book', ['file_path' => 'tenants/1/library/a.pdf', 'meta' => ['allow_read' => true, 'allow_download' => false]]);

    $this->get("/madrasa/library/{$book->id}/file/read")->assertOk();
    $this->get("/madrasa/library/{$book->id}/file/download")->assertNotFound();
    $this->get('/madrasa/library')->assertInertia(fn (Assert $page) => $page
        ->where('items.data.0.can_read', true)->where('items.data.0.can_download', false)->missing('items.data.0.file_path'));

    PublicTenant::run($this->tenant, fn () => $book->update(['is_published' => false]));
    $this->get("/madrasa/library/{$book->id}/file/read")->assertNotFound();
});

test('settings drive statistics, sections and prayer times', function () {
    $owner = memberOf($this->tenant, Tenant::ROLE_OWNER);
    entry($this->tenant, 'stat', ['meta' => ['source' => 'manual', 'value' => 120]]);
    entry($this->tenant, 'stat', ['meta' => ['source' => 'students']]);

    $this->actingAs($owner)->get('/admin/homepage')->assertOk();
    $settings = $this->actingAs($owner)->get('/admin/homepage')->viewData('page')['props']['settings'];
    $settings['prayer'] = [...$settings['prayer'], 'latitude' => 33.1, 'longitude' => 71.1];
    $this->actingAs($owner)->put('/admin/homepage/settings', $settings)->assertSessionHasNoErrors();
    auth()->logout();

    $props = $this->get('/madrasa')->viewData('page')['props'];
    $sections = array_column($props['sections'], 'data', 'key');

    // Zero counts are never advertised.
    expect($sections['stats']->items)->toHaveCount(1)
        ->and($sections['stats']->items[0]['value'])->toBe(120)
        ->and($sections['prayer']->times['fajr'])->toMatch('/^\d\d:\d\d$/');

    $settings['sections'] = array_map(fn (array $s) => [...$s, 'enabled' => $s['key'] === 'contact'], $settings['sections']);
    $this->actingAs($owner)->put('/admin/homepage/settings', $settings)->assertSessionHasNoErrors();
    auth()->logout();

    expect(sectionKeys($this))->toBe(['contact']);
});

test('contact boxes left empty reach the pages as text', function () {
    // An empty box is stored as null. A null WhatsApp number once left the whole home page blank.
    $owner = memberOf($this->tenant, Tenant::ROLE_OWNER);
    $settings = $this->actingAs($owner)->get('/admin/homepage')->viewData('page')['props']['settings'];
    $settings['contact'] = [...$settings['contact'], 'phone' => '', 'whatsapp' => '', 'email' => '', 'map_embed_url' => ''];
    $this->actingAs($owner)->put('/admin/homepage/settings', $settings)->assertSessionHasNoErrors();
    auth()->logout();

    $contact = $this->get('/madrasa')->assertOk()->viewData('page')['props']['site']['contact'];
    expect([$contact['phone'], $contact['whatsapp'], $contact['email'], $contact['map']])->toBe(['', '', '', '']);
});

test('starter content fills empty fields once and never overwrites', function () {
    $owner = memberOf($this->tenant, Tenant::ROLE_OWNER);

    $this->actingAs($owner)->post('/admin/homepage/starter')->assertSessionHasNoErrors();
    $this->actingAs($owner)->post('/admin/homepage/starter')->assertSessionHasNoErrors();

    expect(PublicTenant::run($this->tenant, fn () => HomepageEntry::where('type', 'service')->count()))->toBe(6);
});

test('privacy page exists only once text has been written', function () {
    $this->get('/madrasa/page/privacy')->assertNotFound();
    $this->get('/madrasa/page/nothing')->assertNotFound();
});

test('the contact form stores email and subject and ignores bots', function () {
    $payload = ['name' => 'Visitor', 'phone' => '0300-1234567', 'email' => 'visitor@example.test', 'topic' => 'Admission', 'message' => 'Hello'];

    $this->post(route('contact.send'), $payload)->assertSessionHas('contact_success');
    $this->post(route('contact.send'), [...$payload, 'website' => 'spam'])->assertSessionHas('contact_success');
    $this->post(route('contact.send'), [...$payload, 'email' => 'bad'])->assertSessionHasErrors('email');

    PublicTenant::run($this->tenant, function () {
        expect(ContactInquiry::count())->toBe(1)->and(ContactInquiry::first()->email)->toBe('visitor@example.test');
    });
});

test('the sitemap lists published madrasa pages only', function () {
    $published = entry($this->tenant, 'article');
    $draft = entry($this->tenant, 'department', ['is_published' => false]);

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee("/madrasa/articles/{$published->id}-", false)
        ->assertDontSee('/madrasa/departments', false);
});

test('prayer times agree with the sunrise and sunset calculated by PHP', function () {
    // Gurguri area and Makkah, at both solstices.
    foreach ([[33.1, 71.1, 'Asia/Karachi'], [21.42, 39.83, 'Asia/Riyadh']] as [$lat, $lng, $zone]) {
        foreach (['2026-06-21', '2026-12-21'] as $day) {
            $date = new DateTimeImmutable("{$day} 12:00", new DateTimeZone($zone));
            $times = (new PrayerTimes)->for($date, $lat, $lng, $zone);
            $sun = date_sun_info($date->getTimestamp(), $lat, $lng);

            foreach (['sunrise' => $sun['sunrise'], 'maghrib' => $sun['sunset']] as $key => $expected) {
                $actual = new DateTimeImmutable("{$day} {$times[$key]}", new DateTimeZone($zone));
                expect(abs($actual->getTimestamp() - $expected))->toBeLessThanOrEqual(180);
            }

            $order = array_values($times);
            $sorted = $order;
            sort($sorted);
            expect($order)->toBe($sorted);
        }
    }
});

test('class and student notices are never public, and every news category saves', function () {
    PublicTenant::run($this->tenant, function () {
        foreach (['all' => 'news', 'students' => 'event', 'class' => 'general'] as $audience => $type) {
            Notice::create(['title' => "Notice for {$audience}", 'type' => $type, 'is_published' => true, 'published_at' => now()])
                ->forceFill(['audience' => $audience])->save();
        }
    });

    $this->get('/madrasa/news')->assertInertia(fn (Assert $page) => $page
        ->has('items.data', 1)->where('items.data.0.title', 'Notice for all'));
    $this->get('/madrasa/search?q=NOTICE')->assertInertia(fn (Assert $page) => $page->has('results.news', 1));
});

test('editing a notice title elsewhere replaces its website translation', function () {
    PublicTenant::run($this->tenant, function () {
        $notice = Notice::create(['title' => 'Old', 'type' => 'news', 'is_published' => true, 'translations' => ['title' => ['en' => 'Old'], 'summary' => ['en' => 'Kept']]]);
        $notice->update(['title' => 'New']);

        expect($notice->fresh()->translations)->toBe(['summary' => ['en' => 'Kept']]);
    });
});

test('a configured madrasa website is the home page, in Urdu', function () {
    $this->get('/')->assertOk()
        ->assertSee('<link rel="canonical" href="https://example.test/">', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')->where('locale', 'ur')->where('direction', 'rtl')
            ->where('site.name', 'Public Madrasa'));

    // The same page stays at /madrasa and names "/" as its one address.
    $this->get('/madrasa')->assertOk()->assertSee('<link rel="canonical" href="https://example.test/">', false);

    $this->get('/software')->assertOk()
        ->assertSee('<link rel="canonical" href="https://example.test/software">', false)
        ->assertInertia(fn (Assert $page) => $page->component('landing')->where('locale', 'en'));

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>https://example.test/</loc>', false)
        ->assertSee('<loc>https://example.test/software</loc>', false)
        ->assertDontSee('<loc>https://example.test/madrasa</loc>', false);
});

test('the home page keeps the software page when switched off or misconfigured', function (array $settings) {
    config($settings);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('landing')->where('locale', 'en'));
})->with([
    'switched off' => [['madrasa.site_is_home' => false]],
    'no tenant set' => [['madrasa.public_tenant_id' => null]],
    'tenant does not exist' => [['madrasa.public_tenant_id' => 999999]],
]);

test('signed in users opening the home page go to the dashboard', function () {
    $this->actingAs(memberOf($this->tenant, Tenant::ROLE_ADMIN))->get('/')->assertRedirect(route('dashboard'));
});
