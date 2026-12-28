<?php

use App\Models\HomepageEntry;
use App\Models\Notice;
use App\Models\PositionHolder;
use App\Models\Tenant;
use App\Models\User;
use App\Services\HomepageSettings;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The website screen of the office: every action a madrasa has there, and what
 * visitors then see.
 */

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->tenant = Tenant::create(['name' => 'Public Madrasa']);
    $this->other = Tenant::create(['name' => 'Other Madrasa']);
    config(['madrasa.public_tenant_id' => $this->tenant->id, 'app.url' => 'https://example.test']);
    $this->owner = websiteUser($this->tenant, Tenant::ROLE_OWNER);
});

function websiteUser(Tenant $tenant, string $role): User
{
    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['role' => $role]);

    return $user;
}

/** @param array<string, mixed> $attributes */
function websiteEntry(Tenant $tenant, string $type, string $title, array $attributes = []): HomepageEntry
{
    return PublicTenant::run($tenant, fn () => HomepageEntry::create([
        'type' => $type, 'title' => ['en' => $title], 'is_published' => true, ...$attributes,
    ]));
}

/** @return array<string, mixed> */
function websiteProps($test, string $address): array
{
    return $test->get($address)->assertOk()->viewData('page')['props'];
}

/** @return array<string, mixed> */
function holderForm(array $changes = []): array
{
    return [
        'name' => 'Muhammad Bilal', 'father' => 'Abdul Rahman', 'course' => 'Hifz', 'exam' => 'internal',
        'rank' => 1, 'marks' => 480, 'total' => 500, 'quote' => '', 'is_published' => '1', ...$changes,
    ];
}

test('the screen opens on an overview, and old settings links still work', function () {
    $props = websiteProps($this->actingAs($this->owner), '/admin/homepage');

    expect($props['tab'])->toBe('overview')
        ->and(array_column($props['steps'], 'key'))->toContain('logo', 'slide', 'department')
        // The madrasa named in the server settings already has the built-in logo.
        ->and(array_keys(array_filter(array_column($props['steps'], 'done', 'key'))))->toBe(['logo'])
        ->and(array_column($props['sections'], 'state', 'key'))->toMatchArray(['hero' => 'shown', 'news' => 'empty'])
        ->and($props['entries'])->toBeNull();

    websiteEntry($this->tenant, 'department', 'Hifz');
    $props = websiteProps($this->actingAs($this->owner), '/admin/homepage');
    expect(array_column($props['steps'], 'done', 'key')['department'])->toBeTrue()
        ->and(array_column($props['sections'], 'state', 'key')['departments'])->toBe('shown');

    expect(websiteProps($this->actingAs($this->owner), '/admin/homepage?tab=settings')['tab'])->toBe('identity')
        ->and(websiteProps($this->actingAs($this->owner), '/admin/homepage?tab=nonsense')['tab'])->toBe('overview');
});

test('every part of the screen opens', function (string $tab) {
    $this->actingAs($this->owner)->get("/admin/homepage?tab={$tab}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/homepage')->where('tab', $tab));
})->with([
    'sections', 'identity', 'about', 'contact', 'pages', 'menu', 'prayer', 'more',
    'slide', 'service', 'stat', 'department', 'news', 'question', 'article', 'book', 'gallery', 'holder',
]);

test('one press shows an entry or takes it off the website', function () {
    $draft = websiteEntry($this->tenant, 'department', 'Tajweed', ['is_published' => false]);
    $address = "/admin/homepage/entries/department/{$draft->id}/publish";

    $this->get("/madrasa/departments/{$draft->id}")->assertNotFound();
    $this->actingAs($this->owner)->patch($address, ['is_published' => true])->assertSessionHasNoErrors();
    $this->get("/madrasa/departments/{$draft->id}")->assertOk();
    $this->actingAs($this->owner)->patch($address, ['is_published' => false])->assertSessionHasNoErrors();
    $this->get("/madrasa/departments/{$draft->id}")->assertNotFound();
});

test('an answer without its scholar cannot be published by the switch either', function () {
    $question = websiteEntry($this->tenant, 'question', 'Is it allowed?', ['is_published' => false]);

    $this->actingAs($this->owner)
        ->patch("/admin/homepage/entries/question/{$question->id}/publish", ['is_published' => true])
        ->assertSessionHasErrors('message');

    expect(PublicTenant::run($this->tenant, fn () => $question->fresh()->is_published))->toBeFalse();
});

test('the arrows change the order visitors see', function () {
    $entries = collect(['First', 'Second', 'Third'])->map(fn (string $name) => websiteEntry($this->tenant, 'department', $name));
    $order = fn (): array => array_column(websiteProps($this, '/madrasa/departments')['items']['data'], 'title');
    $move = fn (HomepageEntry $entry, string $way) => $this->actingAs($this->owner)
        ->patch("/admin/homepage/entries/department/{$entry->id}/move", ['direction' => $way]);

    // They all have the same number at first, as entries from before the arrows do.
    expect($order())->toBe(['First', 'Second', 'Third']);
    $move($entries[2], 'up')->assertSessionHasNoErrors();
    expect($order())->toBe(['First', 'Third', 'Second']);
    $move($entries[0], 'down');
    expect($order())->toBe(['Third', 'First', 'Second']);

    // At the end there is nowhere to go, and nothing breaks.
    $move($entries[1], 'down')->assertSessionHasNoErrors();
    expect($order())->toBe(['Third', 'First', 'Second']);
    $move($entries[1], 'sideways')->assertSessionHasErrors('direction');

    $this->actingAs($this->owner)->post('/admin/homepage/entries/department', ['title' => ['en' => 'New'], 'is_published' => '1']);
    expect($order())->toBe(['Third', 'First', 'Second', 'New']);

    $article = websiteEntry($this->tenant, 'article', 'By date');
    $this->actingAs($this->owner)->patch("/admin/homepage/entries/article/{$article->id}/move", ['direction' => 'up'])->assertNotFound();
});

test('position holders are added, corrected and taken away by the office', function () {
    $this->actingAs($this->owner)->post('/admin/homepage/entries/holder', holderForm([
        'image' => UploadedFile::fake()->image('student.jpg', 600, 600),
    ]))->assertSessionHasNoErrors();

    $holder = PublicTenant::run($this->tenant, fn () => PositionHolder::firstOrFail());
    expect($holder->tenant_id)->toBe($this->tenant->id);
    Storage::disk('public')->assertExists($holder->photo_path);

    $seen = websiteProps($this, '/madrasa')['positionHolders'];
    expect($seen)->toHaveCount(1)->and($seen[0]['name'])->toBe('Muhammad Bilal');

    $this->actingAs($this->owner)->post("/admin/homepage/entries/holder/{$holder->id}", holderForm([
        'name' => 'Bilal Ahmad', 'remove_image' => '1',
    ]))->assertSessionHasNoErrors();
    $changed = PublicTenant::run($this->tenant, fn () => $holder->fresh());
    expect($changed->name)->toBe('Bilal Ahmad')->and($changed->photo_path)->toBeNull();
    Storage::disk('public')->assertMissing($holder->photo_path);

    expect(websiteProps($this->actingAs($this->owner), '/admin/homepage?tab=holder&q=Bilal')['entries']['data'])->toHaveCount(1)
        ->and(websiteProps($this->actingAs($this->owner), '/admin/homepage?tab=holder&q=Nobody')['entries']['data'])->toBeEmpty();

    $this->actingAs($this->owner)->delete("/admin/homepage/entries/holder/{$holder->id}")->assertSessionHasNoErrors();
    expect(websiteProps($this, '/madrasa')['positionHolders'])->toBeEmpty();
});

test('impossible values are refused beside their box', function () {
    $send = fn (string $type, array $form) => $this->actingAs($this->owner)->post("/admin/homepage/entries/{$type}", $form);

    $send('holder', holderForm(['marks' => 501]))->assertSessionHasErrors('marks');
    $send('holder', holderForm(['rank' => 0]))->assertSessionHasErrors('rank');
    $send('holder', holderForm(['exam' => 'made-up']))->assertSessionHasErrors('exam');
    $send('stat', ['title' => ['en' => 'Students'], 'source' => 'manual', 'value' => ''])->assertSessionHasErrors('value');
    $send('stat', ['title' => ['en' => 'Students'], 'source' => 'students', 'value' => ''])->assertSessionHasNoErrors();
    $send('department', ['title' => ['ur' => '', 'en' => '', 'ar' => '']])->assertSessionHasErrors('title.ur');
});

test('a picture and a book file can be taken away again', function () {
    $this->actingAs($this->owner)->post('/admin/homepage/entries/book', [
        'title' => ['en' => 'Forty Hadith'], 'is_published' => '1', 'allow_read' => '1',
        'image' => UploadedFile::fake()->image('cover.jpg', 400, 600),
        'file' => UploadedFile::fake()->createWithContent('book.pdf', "%PDF-1.4\n%%EOF"),
    ])->assertSessionHasNoErrors();
    $book = PublicTenant::run($this->tenant, fn () => HomepageEntry::firstOrFail());
    Storage::disk('public')->assertExists($book->image_path);
    Storage::disk('local')->assertExists($book->file_path);

    $this->actingAs($this->owner)->post("/admin/homepage/entries/book/{$book->id}", [
        'title' => ['en' => 'Forty Hadith'], 'is_published' => '1', 'allow_read' => '1',
        'remove_image' => '1', 'remove_file' => '1',
    ])->assertSessionHasNoErrors();

    $changed = PublicTenant::run($this->tenant, fn () => $book->fresh());
    expect($changed->image_path)->toBeNull()->and($changed->file_path)->toBeNull();
    Storage::disk('public')->assertMissing($book->image_path);
    Storage::disk('local')->assertMissing($book->file_path);
    $this->get("/madrasa/library/{$book->id}/file/read")->assertNotFound();
});

test('saving one part leaves every other part and the pictures alone', function () {
    $save = fn (array $form) => $this->actingAs($this->owner)->put('/admin/homepage/settings', $form)->assertSessionHasNoErrors();
    $stored = fn (): array => PublicTenant::run($this->tenant, fn () => app(HomepageSettings::class)->get());

    $save(['footer' => ['text' => ['en' => 'Our footer']]]);
    $this->actingAs($this->owner)->post('/admin/homepage/settings/images/about', [
        'image' => UploadedFile::fake()->image('campus.jpg', 900, 600),
    ])->assertSessionHasNoErrors();
    $picture = $stored()['about']['image_path'];
    expect($picture)->toStartWith("tenants/{$this->tenant->id}/");

    // The form of this part also knows the address of the picture, and must not be able to change it.
    $about = [...$stored()['about'], 'intro' => ['en' => 'Who we are'], 'image_path' => 'tenants/9/other.webp'];
    $save(['about' => $about]);

    expect($stored()['about']['intro']['en'])->toBe('Who we are')
        ->and($stored()['about']['image_path'])->toBe($picture)
        ->and($stored()['footer']['text']['en'])->toBe('Our footer');

    $this->actingAs($this->owner)->post('/admin/homepage/settings/images/about', ['remove' => true])->assertSessionHasNoErrors();
    expect($stored()['about']['image_path'])->toBeNull();
    Storage::disk('public')->assertMissing($picture);
});

test('a refused setting is explained in words people know', function () {
    $refusal = fn (array $form, string $box): string => $this->actingAs($this->owner)
        ->put('/admin/homepage/settings', $form)->assertSessionHasErrors($box)
        ->getSession()->get('errors')->first($box);
    $blank = ['ur' => '', 'en' => '', 'ar' => ''];
    $contact = ['address' => $blank, 'hours' => $blank, 'phone' => '', 'whatsapp' => '', 'email' => '', 'map_embed_url' => ''];
    $item = ['label' => ['en' => 'Home'], 'url' => '/madrasa', 'children' => []];

    expect($refusal(['nav' => [[...$item, 'url' => 'javascript:alert(1)']]], 'nav.0.url'))->toStartWith('Choose a page')
        ->and($refusal(['nav' => [[...$item, 'url' => '']]], 'nav.0.url'))->toStartWith('Choose a page')
        ->and($refusal(['nav' => [[...$item, 'label' => $blank]]], 'nav.0.label.ur'))->toBe('Write this in at least one language.')
        ->and($refusal(['contact' => [...$contact, 'phone' => 'call me']], 'contact.phone'))->toStartWith('Write the number')
        ->and($refusal(['contact' => [...$contact, 'map_embed_url' => 'https://evil.test/embed']], 'contact.map_embed_url'))->toStartWith('Paste the code')
        ->and($refusal(['social' => ['facebook' => 'facebook.com/us']], 'social.facebook'))->toStartWith('Write the full address');

    $this->actingAs($this->owner)->put('/admin/homepage/settings', ['nav' => [$item]])->assertSessionHasNoErrors();
});

test('a section carries the heading the madrasa wrote, or none', function () {
    websiteEntry($this->tenant, 'department', 'Hifz');
    $sections = PublicTenant::run($this->tenant, fn () => app(HomepageSettings::class)->get()['sections']);
    foreach ($sections as &$section) {
        if ($section['key'] === 'departments') {
            $section['title'] = ['en' => 'What we teach', 'ur' => '', 'ar' => ''];
            $section['text'] = ['en' => 'From Nazra to Dars-e-Nizami', 'ur' => '', 'ar' => ''];
        }
    }
    unset($section);

    $this->actingAs($this->owner)->put('/admin/homepage/settings', ['sections' => $sections])->assertSessionHasNoErrors();
    auth()->logout();

    $shown = collect(websiteProps($this, '/madrasa')['sections'])->keyBy('key');
    expect($shown['departments']['title'])->toBe('What we teach')
        ->and($shown['departments']['text'])->toBe('From Nazra to Dars-e-Nizami')
        ->and($shown['contact']['title'])->toBe('');
});

test('news is published at the hour of the madrasa, not of the server', function () {
    // Pakistan is five hours ahead of the server.
    $this->travelTo('2027-03-01 08:00:00');
    $this->actingAs($this->owner)->post('/admin/homepage/entries/article', [
        'title' => ['en' => 'Ramadan timetable'], 'category' => 'fiqh', 'is_published' => '1', 'published_at' => '2027-03-01T14:00',
    ])->assertSessionHasNoErrors();
    $list = fn (): array => websiteProps($this, '/madrasa/articles')['items']['data'];

    $row = websiteProps($this->actingAs($this->owner), '/admin/homepage?tab=article')['entries']['data'][0];
    expect($row['published_at'])->toStartWith('2027-03-01T14:00')
        ->and($row['scheduled'])->toBeTrue()
        ->and($list())->toBeEmpty();

    $this->travelTo('2027-03-01 09:01:00');
    expect($list())->toHaveCount(1);
});

test('a notice for students or one class is not offered as website news', function () {
    PublicTenant::run($this->tenant, function (): void {
        foreach (['all' => 'For everyone', 'students' => 'For students'] as $audience => $title) {
            Notice::forceCreate([
                'tenant_id' => $this->tenant->id, 'title' => $title, 'body' => $title, 'type' => 'general', 'audience' => $audience,
                'is_published' => true, 'published_at' => now()->subDay(), 'created_by' => $this->owner->id,
            ]);
        }
    });
    $private = PublicTenant::run($this->tenant, fn () => Notice::where('audience', 'students')->firstOrFail());

    $rows = websiteProps($this->actingAs($this->owner), '/admin/homepage?tab=news')['entries']['data'];
    expect(array_column(array_column($rows, 'title'), 'en'))->toBe(['For everyone']);
    $this->actingAs($this->owner)->patch("/admin/homepage/entries/news/{$private->id}/publish", ['is_published' => false])->assertNotFound();
    $this->actingAs($this->owner)->delete("/admin/homepage/entries/news/{$private->id}")->assertNotFound();
});

test('the app block stays away without a link, and the words for search engines are used', function () {
    $this->actingAs($this->owner)->put('/admin/homepage/settings', [
        'app' => ['description' => ['en' => 'Our app'], 'play_url' => null, 'store_url' => null],
        'seo' => ['title' => ['en' => 'Best Hifz in town'], 'description' => ['en' => 'Admissions all year']],
    ])->assertSessionHasNoErrors();
    auth()->logout();

    $response = $this->get('/madrasa')->assertOk()->assertSee('Best Hifz in town')->assertSee('Admissions all year');
    expect(array_column($response->viewData('page')['props']['sections'], 'key'))->not->toContain('app');
});

test('deleting the last entry of a page leads back to a page with entries', function () {
    foreach (range(1, 16) as $i) {
        websiteEntry($this->tenant, 'department', "Department {$i}");
    }
    $last = websiteProps($this->actingAs($this->owner), '/admin/homepage?tab=department&page=2')['entries']['data'][0];
    $this->actingAs($this->owner)->delete("/admin/homepage/entries/department/{$last['id']}")->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get('/admin/homepage?tab=department&page=2')->assertRedirectContains('page=1');
});

test('the new actions are closed to other roles and other madrasas', function () {
    $record = websiteEntry($this->tenant, 'department', 'Hifz');
    $holder = PublicTenant::run($this->tenant, fn () => PositionHolder::create([
        'name' => 'Bilal', 'course' => 'Hifz', 'exam' => 'internal', 'rank' => 1, 'marks' => 90, 'total' => 100, 'is_published' => true,
    ]));
    $actions = [
        ["/admin/homepage/entries/department/{$record->id}/publish", ['is_published' => false]],
        ["/admin/homepage/entries/department/{$record->id}/move", ['direction' => 'up']],
        ["/admin/homepage/entries/holder/{$holder->id}/publish", ['is_published' => false]],
    ];

    foreach ($actions as [$address, $form]) {
        $this->patch($address, $form)->assertRedirect(route('login'));
    }
    foreach ([Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] as $role) {
        $user = websiteUser($this->tenant, $role);
        foreach ($actions as [$address, $form]) {
            $this->actingAs($user)->patch($address, $form)->assertForbidden();
        }
    }
    $outsider = websiteUser($this->other, Tenant::ROLE_OWNER);
    foreach ($actions as [$address, $form]) {
        $this->actingAs($outsider)->patch($address, $form)->assertNotFound();
    }
    $this->actingAs($outsider)->post("/admin/homepage/entries/holder/{$holder->id}", holderForm())->assertNotFound();
    $this->actingAs($outsider)->delete("/admin/homepage/entries/holder/{$holder->id}")->assertNotFound();
    expect(websiteProps($this->actingAs($outsider), '/admin/homepage?tab=holder')['entries']['data'])->toBeEmpty()
        ->and(PublicTenant::run($this->tenant, fn () => [$record->fresh()->is_published, $holder->fresh()->name]))->toBe([true, 'Bilal']);
});
