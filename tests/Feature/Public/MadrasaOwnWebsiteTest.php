<?php

use App\Models\ContactInquiry;
use App\Models\HomepageEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\HomepageSettings;
use App\Support\Homepage\PublicTenant;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['madrasa.public_tenant_id' => null, 'app.url' => 'https://example.test']);
    $this->north = Tenant::create(['name' => 'North Madrasa']);
    $this->south = Tenant::create(['name' => 'South Madrasa']);
    $this->north->forceFill(['website_enabled' => true])->save();
    $this->owner = User::factory()->create();
    $this->south->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
});

function siteEntry(Tenant $tenant, string $title): HomepageEntry
{
    return PublicTenant::run($tenant, fn () => HomepageEntry::create([
        'type' => 'department', 'title' => ['ur' => '', 'en' => $title, 'ar' => ''], 'is_published' => true,
    ]));
}

test('each open madrasa has its own website in Urdu, and a closed one does not exist for visitors', function () {
    $this->get('/m/north-madrasa')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('welcome')->where('locale', 'ur')->where('site.name', 'North Madrasa')
        ->where('site.base', '/m/north-madrasa')->where('site.preview', false)
        ->where('seo.url', 'https://example.test/m/north-madrasa'));

    foreach (['/m/south-madrasa', '/m/south-madrasa/page/about', '/m/no-such-madrasa'] as $closed) {
        $this->get($closed)->assertNotFound();
    }
    $this->post('/m/south-madrasa/contact', ['name' => 'A', 'phone' => '1', 'topic' => 'x', 'message' => 'y'])->assertNotFound();
});

test('one website never shows another madrasa content', function () {
    $mine = siteEntry($this->north, 'North Hifz');
    $foreign = siteEntry($this->south, 'South Hifz');

    $this->get('/m/north-madrasa/departments')->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.id', $mine->id));
    $this->get("/m/north-madrasa/departments/{$mine->id}")->assertOk();
    $this->get("/m/north-madrasa/departments/{$foreign->id}")->assertNotFound();
    $this->get('/m/north-madrasa/search?q=Hifz')->assertInertia(fn (Assert $page) => $page->has('results.departments', 1));
});

test('messages and results stay with the madrasa of the address', function () {
    foreach ([$this->north, $this->south] as $tenant) {
        DB::table('students')->insert(['tenant_id' => $tenant->id, 'name' => "Student of {$tenant->name}", 'roll_number' => '101', 'registration_number' => 'R1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }
    $student = DB::table('students')->where('tenant_id', $this->south->id)->value('id');
    $class = DB::table('classes')->insertGetId(['tenant_id' => $this->south->id, 'name' => 'A', 'session' => '2026', 'created_at' => now(), 'updated_at' => now()]);
    $subject = DB::table('subjects')->insertGetId(['tenant_id' => $this->south->id, 'class_id' => $class, 'name' => 'Fiqh', 'created_at' => now(), 'updated_at' => now()]);
    $exam = DB::table('exams')->insertGetId(['tenant_id' => $this->south->id, 'class_id' => $class, 'title' => 'Annual', 'type' => 'annual', 'exam_date' => '2026-05-01', 'is_published' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('results')->insert(['tenant_id' => $this->south->id, 'exam_id' => $exam, 'student_id' => $student, 'subject_id' => $subject, 'marks_obtained' => 80, 'created_at' => now(), 'updated_at' => now()]);
    $this->south->forceFill(['website_enabled' => true])->save();

    $lookup = ['roll' => '101', 'reg' => 'R1'];
    $this->post('/m/north-madrasa/results/internal', $lookup)->assertSessionHas('result_error')->assertSessionMissing('result_data');
    $this->flushSession();
    $this->post('/m/south-madrasa/results/internal', $lookup)->assertSessionHas('result_data', fn (array $data): bool => $data['name'] === 'Student of South Madrasa');

    $message = ['name' => 'Visitor', 'phone' => '0300', 'topic' => 'Admission', 'message' => 'Hello'];
    $this->post('/m/north-madrasa/contact', $message)->assertSessionHas('contact_success');
    expect(ContactInquiry::query()->withoutGlobalScopes()->pluck('tenant_id')->all())->toBe([$this->north->id]);

    // After the plan has ended the site can be read, but takes no new messages.
    $this->north->forceFill(['access_ends_on' => now()->subYear()])->save();
    $this->flushSession();
    $this->get('/m/north-madrasa')->assertOk();
    $this->post('/m/north-madrasa/contact', $message)->assertSessionHas('contact_error');
    expect(ContactInquiry::query()->withoutGlobalScopes()->count())->toBe(1);

    $this->north->forceFill(['access_ends_on' => null, 'status' => Tenant::STATUS_SUSPENDED])->save();
    $this->get('/m/north-madrasa')->assertNotFound();
});

test('the owner previews a closed website, and nobody else can', function () {
    $teacher = User::factory()->create();
    $this->south->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($this->owner)->get('/m/south-madrasa')->assertOk()->assertInertia(fn (Assert $page) => $page->where('site.preview', true));
    $this->actingAs($teacher)->get('/m/south-madrasa')->assertNotFound();
    // An open site can be read while signed in to another madrasa.
    $this->get('/m/north-madrasa')->assertOk()->assertInertia(fn (Assert $page) => $page->where('site.name', 'North Madrasa'));
});

test('the owner opens the website and changes its address', function () {
    $this->actingAs($this->owner);
    $url = route('admin.homepage.website');

    $this->put($url, ['enabled' => true, 'slug' => 'north-madrasa'])->assertSessionHasErrors('slug');
    $this->put($url, ['enabled' => true, 'slug' => 'Bad Name!'])->assertSessionHasErrors('slug');
    $this->put($url, ['enabled' => true, 'slug' => ' Dar-Ul-Uloom '])->assertSessionHasNoErrors();
    auth()->logout();
    $this->get('/m/dar-ul-uloom')->assertOk();
    $this->get('/m/south-madrasa')->assertNotFound();
    expect($this->north->fresh()->slug)->toBe('north-madrasa');

    $admin = User::factory()->create();
    $this->south->users()->attach($admin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    $this->flushSession();
    $this->actingAs($admin)->put($url, ['enabled' => false, 'slug' => 'dar-ul-uloom'])->assertForbidden();
});

test('the sitemap lists open websites only', function () {
    $this->get('/sitemap.xml')->assertOk()->assertSee('https://example.test/m/north-madrasa')->assertDontSee('south-madrasa');
});

test('a madrasa never carries the logo, picture or details of another', function () {
    config(['madrasa.public_tenant_id' => $this->north->id]);
    $seal = '/madrasa-logo.png';

    // The seal belongs to the madrasa named in the settings.
    $this->get('/madrasa')->assertInertia(fn (Assert $page) => $page->where('site.logo', $seal));

    $this->south->forceFill(['website_enabled' => true])->save();
    $this->get('/m/south-madrasa')->assertOk()
        ->assertDontSee('madrasa-logo.png')->assertDontSee('og:image', false)
        ->assertInertia(fn (Assert $page) => $page->where('site.logo', '/images/madrasa.svg'));

    $this->south->update(['logo_path' => 'tenants/2/logo.png']);
    $this->get('/m/south-madrasa')
        ->assertSee('<meta property="og:image" content="https://example.test/storage/tenants/2/logo.png">', false)
        ->assertInertia(fn (Assert $page) => $page->where('site.logo', '/storage/tenants/2/logo.png'));
});

test('starter content uses the madrasa own details, never those of another', function () {
    config(['madrasa.public_tenant_id' => $this->north->id]);
    $this->south->update(['contact_phone' => '+92 311 2223334', 'contact_email' => 'office@south.test', 'address' => 'Multan']);

    $this->actingAs($this->owner)->withSession(['current_tenant_id' => $this->south->id])
        ->post('/admin/homepage/starter')->assertSessionHasNoErrors();

    $settings = PublicTenant::run($this->south, fn () => app(HomepageSettings::class)->get());

    expect($settings['contact'])->toMatchArray(['phone' => '+92 311 2223334', 'email' => 'office@south.test', 'whatsapp' => ''])
        ->and($settings['contact']['address']['ur'])->toBe('Multan')
        ->and(array_filter($settings['identity']['name']))->toBe([])
        ->and(array_filter($settings['about']['founder']))->toBe([])
        ->and($settings['about']['established'])->toBeEmpty()
        ->and(array_filter($settings['footer']['text']))->not->toBe([]);
});
