<?php

use App\Mail\PortalLoginReady;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Notifications\MadrasaInvitationNotification;
use App\Notifications\MadrasaStatusNotification;
use App\Services\PasswordSetupLink;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    Mail::fake();
    Storage::fake('public');
    config(['madrasa.public_tenant_id' => null]);
    $this->travelTo(now()->setDate(2026, 12, 26)->setTime(8, 0));
    $this->platform = User::factory()->create();
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->owner = User::factory()->create();
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
});

/** @param array<string, mixed> $changes */
function registerMadrasa(array $changes = []): TestResponse
{
    return test()->post(route('platform.madrasas.store'), [
        'name' => 'Jamia Arqam', 'registration_number' => ' PB-  123 ', 'contact_email' => 'office@example.com', 'contact_phone' => '+92 300 1234567',
        'whatsapp' => '0300-1234567', 'country' => 'PK', 'city' => 'Karak', 'address' => 'Main road', 'slug' => 'Jamia-Arqam',
        'admin_name' => 'Umer Khan', 'admin_email' => 'Umer@Example.com', 'admin_phone' => '03001234567', 'admin_login' => 'link',
        'plan' => 'trial', 'access_ends_on' => '2027-01-25', 'open' => true, ...$changes,
    ]);
}

/** @param array<string, mixed> $changes */
function changeMadrasa(Tenant $madrasa, array $changes): TestResponse
{
    return test()->patch(route('platform.madrasas.update', $madrasa), ['name' => $madrasa->name, 'slug' => $madrasa->slug, ...$changes]);
}

function deleteMadrasa(Tenant $madrasa, ?string $name = null, string $reason = 'Closed by its owner'): TestResponse
{
    return test()->delete(route('platform.madrasas.destroy', $madrasa), ['name' => $name ?? $madrasa->name, 'reason' => $reason]);
}

// Registering

test('registering a madrasa makes it ready for its administrator', function () {
    $this->actingAs($this->platform);
    $this->get(route('platform.madrasas.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('platform/madrasas/form')->where('madrasa', null)->where('trialEndsOn', '2027-01-25'));

    $response = registerMadrasa(['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])->assertSessionHasNoErrors();

    $madrasa = Tenant::query()->where('slug', 'jamia-arqam')->sole();
    $response->assertRedirect(route('platform.madrasas.show', $madrasa));
    expect($madrasa->only(['name', 'registration_number', 'whatsapp', 'country', 'city', 'address', 'status', 'is_trial', 'plan_id']))->toBe([
        'name' => 'Jamia Arqam', 'registration_number' => 'PB- 123', 'whatsapp' => '0300-1234567', 'country' => 'PK', 'city' => 'Karak',
        'address' => 'Main road', 'status' => 'active', 'is_trial' => true, 'plan_id' => null,
    ])
        ->and($madrasa->access_ends_on->toDateString())->toBe('2027-01-25')
        ->and($madrasa->approved_at)->not->toBeNull()
        ->and(DB::table('admission_departments')->where('tenant_id', $madrasa->id)->exists())->toBeTrue();
    Storage::disk('public')->assertExists($madrasa->logo_path);

    $administrator = User::query()->where('email', 'umer@example.com')->sole();
    expect($madrasa->users()->sole()->is($administrator))->toBeTrue()
        ->and($madrasa->users()->sole()->pivot->role)->toBe(Tenant::ROLE_OWNER)
        ->and($administrator->must_change_password)->toBeTrue()
        ->and($administrator->isPlatformAdmin())->toBeFalse()
        ->and(PlatformAuditLog::query()->where('tenant_id', $madrasa->id)->pluck('action')->all())->toBe(['registered', 'admin_created']);
    Mail::assertSent(PortalLoginReady::class, fn (PortalLoginReady $mail): bool => $mail->hasTo('umer@example.com') && $mail->madrasa === 'Jamia Arqam');
});

test('the administrator chooses a password with the link and opens the new madrasa', function () {
    $this->actingAs($this->platform);
    registerMadrasa()->assertSessionHasNoErrors();
    $administrator = User::query()->where('email', 'umer@example.com')->sole();
    $link = app(PasswordSetupLink::class)->for($administrator);
    $this->post(route('logout'));

    $this->post($link, ['password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123'])->assertSessionHasNoErrors();
    $this->post(route('login.store'), ['email' => 'umer@example.com', 'password' => 'Strong!Pass123'])->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
    $this->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('tenancy.current.name', 'Jamia Arqam'));
    $this->get(route('platform.home'))->assertForbidden();
});

test('a typed first password works once and must be changed', function () {
    $this->actingAs($this->platform);
    registerMadrasa(['admin_login' => 'password', 'admin_password' => 'short'])->assertSessionHasErrors('admin_password');
    registerMadrasa(['admin_login' => 'password'])->assertSessionHasErrors('admin_password');
    expect(Tenant::query()->count())->toBe(1);

    registerMadrasa(['admin_login' => 'password', 'admin_password' => 'Strong!Pass123'])->assertSessionHasNoErrors();

    $administrator = User::query()->where('email', 'umer@example.com')->sole();
    expect(Hash::check('Strong!Pass123', $administrator->password))->toBeTrue()->and($administrator->must_change_password)->toBeTrue();
    Mail::assertNothingSent();
    $this->actingAs($administrator)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    // The log never holds the password.
    expect(PlatformAuditLog::query()->get()->toJson())->not->toContain('Strong!Pass123');
});

test('an email that already has an account is only invited', function () {
    $person = User::factory()->create(['email' => 'umer@example.com', 'password' => 'Their!Own123']);
    $before = $person->fresh()->password;
    $this->actingAs($this->platform);

    registerMadrasa(['admin_login' => 'password', 'admin_password' => 'Strong!Pass123', 'admin_name' => 'Other Name'])->assertSessionHasNoErrors();

    $madrasa = Tenant::query()->where('slug', 'jamia-arqam')->sole();
    expect($madrasa->users()->exists())->toBeFalse()
        ->and($person->fresh()->password)->toBe($before)
        ->and($person->fresh()->name)->not->toBe('Other Name')
        ->and(User::query()->where('email', 'umer@example.com')->count())->toBe(1);
    Notification::assertSentTo($person, MadrasaInvitationNotification::class);
    $this->get(route('platform.madrasas.show', $madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('needsAdministrator', true)->where('invited.0.email', 'umer@example.com')->where('owners', []));

    $invitation = TenantInvitation::query()->sole();
    $this->actingAs($person)->post(route('invitations.accept', $invitation))->assertRedirect(route('dashboard'));
    expect($madrasa->users()->sole()->pivot->role)->toBe(Tenant::ROLE_OWNER);
});

test('a parent login or a stopped account cannot be made an administrator', function (array $state) {
    User::factory()->create(['email' => 'umer@example.com'])->forceFill($state)->save();
    $this->actingAs($this->platform);

    registerMadrasa()->assertSessionHasErrors('admin_email');

    expect(Tenant::query()->where('slug', 'jamia-arqam')->exists())->toBeFalse()->and(TenantInvitation::query()->exists())->toBeFalse();
})->with([
    'parent' => [['is_parent_account' => true]],
    'switched off' => [['is_active' => false]],
    'waiting' => [['registration_status' => 'pending']],
]);

test('dates follow the day in Pakistan, which begins five hours before the day in UTC', function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(20, 0));
    $this->actingAs($this->platform);
    registerMadrasa()->assertSessionHasNoErrors();
    $madrasa = Tenant::query()->where('slug', 'jamia-arqam')->sole();
    deleteMadrasa($madrasa)->assertSessionHasNoErrors();

    $this->get(route('platform.madrasas.show', $madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('madrasa.created_on', '2026-12-26')->where('madrasa.approved_on', '2026-12-26')->where('madrasa.deleted_on', '2026-12-26'));
});

test('nothing is saved when a detail is taken or wrong', function (array $changes, string $field) {
    $this->madrasa->forceFill(['slug' => 'taken-name', 'registration_number' => 'PB 1'])->save();
    $plan = Plan::query()->create(['name' => 'Old', 'is_active' => false]);
    $this->actingAs($this->platform);

    registerMadrasa(array_map(fn (mixed $value): mixed => $value === ':plan' ? (string) $plan->id : $value, $changes))->assertSessionHasErrors($field);

    expect(Tenant::query()->count())->toBe(1)->and(User::query()->where('email', 'umer@example.com')->exists())->toBeFalse();
})->with([
    'no name' => [['name' => ''], 'name'],
    'address taken' => [['slug' => 'Taken-Name'], 'slug'],
    'address reserved' => [['slug' => 'admin'], 'slug'],
    'address with spaces' => [['slug' => 'my madrasa'], 'slug'],
    'number taken' => [['registration_number' => 'PB  1'], 'registration_number'],
    'wrong country' => [['country' => 'ZZ'], 'country'],
    'wrong phone' => [['contact_phone' => 'call me'], 'contact_phone'],
    'landline as WhatsApp' => [['whatsapp' => '0912345678'], 'whatsapp'],
    'no administrator' => [['admin_email' => ''], 'admin_email'],
    'plan not offered' => [['plan' => ':plan'], 'plan'],
    'plan unknown' => [['plan' => '999'], 'plan'],
    'trial without a last day' => [['access_ends_on' => null], 'access_ends_on'],
    'last day over' => [['access_ends_on' => '2026-12-25'], 'access_ends_on'],
    'file that is no picture' => [['logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')], 'logo'],
]);

test('a madrasa can be registered on a plan, without a web address, and stay closed', function () {
    $plan = Plan::query()->create(['name' => 'Basic', 'student_limit' => 100, 'is_active' => true]);
    $this->actingAs($this->platform);

    registerMadrasa(['name' => 'Admin', 'slug' => '', 'plan' => (string) $plan->id, 'access_ends_on' => null, 'open' => false])->assertSessionHasNoErrors();

    $madrasa = Tenant::query()->where('name', 'Admin')->sole();
    expect($madrasa->status)->toBe('suspended')->and($madrasa->plan_id)->toBe($plan->id)->and($madrasa->is_trial)->toBeFalse()
        ->and($madrasa->access_ends_on)->toBeNull()->and($madrasa->slug)->toBe('admin-2');
});

// Editing

test('details are changed with both values in the log', function () {
    $this->actingAs($this->platform);
    $this->get(route('platform.madrasas.edit', $this->madrasa))->assertOk()->assertInertia(fn (Assert $page) => $page->where('madrasa.name', 'North Madrasa'));

    changeMadrasa($this->madrasa, ['city' => 'Lahore', 'registration_number' => 'PB 7', 'slug' => 'north'])
        ->assertSessionHasNoErrors()->assertRedirect(route('platform.madrasas.show', $this->madrasa));
    changeMadrasa($this->madrasa->refresh(), ['city' => 'Lahore', 'registration_number' => 'PB 7'])->assertSessionHasNoErrors();

    $log = PlatformAuditLog::query()->sole();
    expect($log->action)->toBe('details_changed')
        ->and($log->changes)->toEqualCanonicalizing(['city' => [null, 'Lahore'], 'registration_number' => [null, 'PB 7'], 'slug' => ['north-madrasa', 'north']]);
});

test('editing cannot take the address or number of another madrasa, even a deleted one', function () {
    $other = Tenant::create(['name' => 'South Madrasa']);
    $other->forceFill(['registration_number' => 'PB 9', 'status' => Tenant::STATUS_DELETED])->save();
    $this->actingAs($this->platform);

    changeMadrasa($this->madrasa, ['slug' => 'south-madrasa'])->assertSessionHasErrors('slug');
    changeMadrasa($this->madrasa, ['registration_number' => 'PB 9'])->assertSessionHasErrors('registration_number');
    changeMadrasa($this->madrasa, ['slug' => ''])->assertSessionHasErrors('slug');

    expect($this->madrasa->fresh()->slug)->toBe('north-madrasa');
});

test('a logo is replaced and removed without leaving files behind', function () {
    $this->actingAs($this->platform);
    changeMadrasa($this->madrasa, ['logo' => UploadedFile::fake()->image('one.png')])->assertSessionHasNoErrors();
    $first = $this->madrasa->fresh()->logo_path;
    changeMadrasa($this->madrasa, ['logo' => UploadedFile::fake()->image('two.png')])->assertSessionHasNoErrors();
    $second = $this->madrasa->fresh()->logo_path;

    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);
    changeMadrasa($this->madrasa, ['remove_logo' => true])->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($second);
    expect($this->madrasa->fresh()->logo_path)->toBeNull();
});

test('the owner of a madrasa may keep a reserved address but not take one', function () {
    $this->madrasa->forceFill(['slug' => 'support'])->save();
    $this->actingAs($this->owner);

    $this->put(route('admin.homepage.website'), ['enabled' => true, 'slug' => 'support'])->assertSessionHasNoErrors();
    $this->put(route('admin.homepage.website'), ['enabled' => true, 'slug' => 'platform'])->assertSessionHasErrors('slug');
});

// The administrator

test('a madrasa without an owner can be given one, and one with an owner cannot', function () {
    $empty = Tenant::create(['name' => 'Empty Madrasa']);
    $data = ['admin_name' => 'Ali', 'admin_email' => 'ali@example.com', 'admin_login' => 'link'];
    $this->actingAs($this->platform);

    $this->post(route('platform.madrasas.administrator.store', $empty), $data)->assertSessionHasNoErrors();
    $this->post(route('platform.madrasas.administrator.store', $empty), [...$data, 'admin_email' => 'second@example.com'])->assertSessionHasErrors('admin_email');
    $this->post(route('platform.madrasas.administrator.store', $this->madrasa), $data)->assertSessionHasErrors('admin_email');

    expect($empty->users()->sole()->email)->toBe('ali@example.com')->and($this->madrasa->users()->count())->toBe(1);
});

test('a new sign-in link is only for an owner who has not chosen a password', function () {
    $this->actingAs($this->platform);
    registerMadrasa()->assertSessionHasNoErrors();
    $madrasa = Tenant::query()->where('slug', 'jamia-arqam')->sole();
    $administrator = $madrasa->users()->sole();

    $this->post(route('platform.madrasas.administrator.link', [$madrasa, $administrator]))->assertSessionHasNoErrors()->assertRedirect();
    Mail::assertSentCount(2);
    $this->post(route('platform.madrasas.administrator.link', [$this->madrasa, $administrator]))->assertNotFound();
    $this->post(route('platform.madrasas.administrator.link', [$this->madrasa, $this->owner]))->assertForbidden();
    Mail::assertSentCount(2);
});

// Deleting and restoring

test('a deleted madrasa is closed for everyone and keeps every record', function () {
    PublicTenant::run($this->madrasa, fn () => Student::create(['name' => 'Ahmad', 'status' => 'active']));
    $this->madrasa->forceFill(['website_enabled' => true])->save();
    $this->get(route('madrasa-site.home', ['site' => 'north-madrasa']))->assertOk();
    $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertOk();

    $this->actingAs($this->platform);
    deleteMadrasa($this->madrasa)->assertSessionHasNoErrors()->assertRedirect(route('platform.madrasas.index'));

    $this->madrasa->refresh();
    expect($this->madrasa->status)->toBe('deleted')->and($this->madrasa->deleted_at)->not->toBeNull()
        ->and(DB::table('students')->where('tenant_id', $this->madrasa->id)->count())->toBe(1)
        ->and($this->madrasa->users()->count())->toBe(1);
    Notification::assertSentTo($this->owner, MadrasaStatusNotification::class);

    $this->get(route('platform.madrasas.index'))->assertInertia(fn (Assert $page) => $page->has('madrasas.data', 0)->where('counts.deleted', 1));
    $this->get(route('platform.madrasas.index', ['status' => 'deleted']))->assertInertia(fn (Assert $page) => $page->has('madrasas.data', 1));
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('madrasa.deleted_on', '2026-12-26')->where('madrasa.kept_until', '2027-03-26')->where('madrasa.can_delete', false));
    $this->get(route('platform.madrasas.edit', $this->madrasa))->assertRedirect(route('platform.madrasas.show', $this->madrasa));

    $this->actingAs($this->owner);
    $this->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')->where('tenancy.current', null)->where('removed', ['North Madrasa']));
    $this->post(route('tenants.switch', $this->madrasa))->assertNotFound();
    $this->get(route('madrasa-site.home', ['site' => 'north-madrasa']))->assertNotFound();
});

test('restoring brings a madrasa back to the status it had', function (string $status, bool $told) {
    $this->madrasa->forceFill(['status' => $status, 'status_reason' => 'Old reason'])->save();
    $this->actingAs($this->platform);
    deleteMadrasa($this->madrasa)->assertSessionHasNoErrors();
    Notification::fake();

    $this->post(route('platform.madrasas.restore', $this->madrasa))->assertSessionHasNoErrors()->assertRedirect(route('platform.madrasas.show', $this->madrasa));
    $this->post(route('platform.madrasas.restore', $this->madrasa))->assertSessionHasErrors('action');

    expect($this->madrasa->refresh()->only(['status', 'status_reason', 'status_before_deletion', 'deleted_at']))
        ->toBe(['status' => $status, 'status_reason' => 'Old reason', 'status_before_deletion' => null, 'deleted_at' => null])
        ->and(PlatformAuditLog::query()->pluck('action')->all())->toBe(['deleted', 'restored']);
    $told ? Notification::assertSentTo($this->owner, MadrasaStatusNotification::class) : Notification::assertNothingSent();
})->with([['active', true], ['suspended', false], ['rejected', false]]);

test('deleting needs the exact name and a reason', function () {
    $this->actingAs($this->platform);

    deleteMadrasa($this->madrasa, 'South Madrasa')->assertSessionHasErrors('name');
    deleteMadrasa($this->madrasa, reason: '')->assertSessionHasErrors('reason');
    deleteMadrasa($this->madrasa, ' North Madrasa ')->assertSessionHasNoErrors();
    deleteMadrasa($this->madrasa)->assertSessionHasErrors('action');

    expect(PlatformAuditLog::query()->sole()->note)->toBe('Closed by its owner');
});

test('a waiting application and the madrasa of this server cannot be deleted', function () {
    $waiting = Tenant::create(['name' => 'Waiting Madrasa']);
    $waiting->forceFill(['status' => Tenant::STATUS_PENDING])->save();
    config(['madrasa.public_tenant_id' => (string) $this->madrasa->id]);
    $this->actingAs($this->platform);

    deleteMadrasa($waiting)->assertSessionHasErrors('action');
    deleteMadrasa($this->madrasa)->assertSessionHasErrors('action');

    expect($waiting->fresh()->status)->toBe('pending')->and($this->madrasa->fresh()->status)->toBe('active');
});

test('a deleted madrasa cannot be changed, paid for, or given a plan', function () {
    $this->madrasa->forceFill(['status' => Tenant::STATUS_DELETED, 'status_before_deletion' => 'active'])->save();
    $this->actingAs($this->platform);

    changeMadrasa($this->madrasa, ['city' => 'Lahore'])->assertSessionHasErrors('action');
    $this->put(route('platform.madrasas.subscription', $this->madrasa), ['access_ends_on' => '2027-12-31'])->assertSessionHasErrors('action');
    $this->patch(route('platform.madrasas.status', $this->madrasa), ['action' => 'reactivate'])->assertSessionHasErrors('action');
    $this->patch(route('platform.madrasas.status', $this->madrasa), ['action' => 'approve'])->assertSessionHasErrors('action');
    $this->post(route('platform.madrasas.administrator.store', $this->madrasa), ['admin_name' => 'Ali', 'admin_email' => 'ali@example.com', 'admin_login' => 'link'])->assertSessionHasErrors('action');

    expect($this->madrasa->fresh()->only(['status', 'city']))->toBe(['status' => 'deleted', 'city' => null]);
});

test('an invitation to a deleted madrasa waits until it is restored', function () {
    $person = User::factory()->create();
    TenantInvitation::query()->create(['tenant_id' => $this->madrasa->id, 'email' => $person->email, 'role' => Tenant::ROLE_ADMIN, 'expires_at' => now()->addDay()]);
    $this->madrasa->forceFill(['status' => Tenant::STATUS_DELETED])->save();

    $this->actingAs($person)->post(route('invitations.accept', TenantInvitation::query()->sole()))->assertNotFound();
    expect($this->madrasa->users()->whereKey($person->id)->exists())->toBeFalse();
});

// Who may do it

test('nobody but the platform owner can register, change, delete or restore', function () {
    $requests = [
        ['get', route('platform.madrasas.create')], ['get', route('platform.madrasas.edit', $this->madrasa)],
        ['post', route('platform.madrasas.store')], ['patch', route('platform.madrasas.update', $this->madrasa)],
        ['delete', route('platform.madrasas.destroy', $this->madrasa)], ['post', route('platform.madrasas.restore', $this->madrasa)],
        ['post', route('platform.madrasas.administrator.store', $this->madrasa)],
        ['post', route('platform.madrasas.administrator.link', [$this->madrasa, $this->owner])],
    ];

    foreach ($requests as [$method, $url]) {
        $this->app['auth']->forgetGuards();
        $this->{$method}($url)->assertRedirect(route('login'));
        $this->actingAs($this->owner)->{$method}($url)->assertForbidden();
    }

    expect($this->madrasa->fresh()->status)->toBe('active')->and(Tenant::query()->count())->toBe(1);
});

// The list

test('the list finds by phone, number and address, and sorts', function () {
    $this->madrasa->forceFill(['contact_phone' => '03001112223', 'registration_number' => 'PB 55', 'access_ends_on' => '2027-05-01'])->save();
    $south = Tenant::create(['name' => 'South Madrasa']);
    $south->forceFill(['access_ends_on' => '2027-02-01'])->save();
    Tenant::create(['name' => 'Central Madrasa']);
    PublicTenant::run($south, fn () => Student::create(['name' => 'Ahmad', 'status' => 'active']));
    $this->actingAs($this->platform);
    $names = fn (array $query): array => collect($this->get(route('platform.madrasas.index', $query))->assertOk()->inertiaProps('madrasas.data'))->pluck('name')->all();

    foreach (['0300111', 'pb 55', 'north-mad'] as $search) {
        expect($names(['search' => $search]))->toBe(['North Madrasa']);
    }
    expect($names([]))->toBe(['Central Madrasa', 'North Madrasa', 'South Madrasa'])
        ->and($names(['sort' => 'name', 'direction' => 'desc']))->toBe(['South Madrasa', 'North Madrasa', 'Central Madrasa'])
        ->and($names(['sort' => 'students', 'direction' => 'desc'])[0])->toBe('South Madrasa')
        ->and($names(['sort' => 'ends_on', 'direction' => 'asc']))->toBe(['South Madrasa', 'North Madrasa', 'Central Madrasa'])
        ->and($names(['sort' => 'ends_on', 'direction' => 'desc']))->toBe(['North Madrasa', 'South Madrasa', 'Central Madrasa']);
    $this->get(route('platform.madrasas.index', ['sort' => 'password']))->assertSessionHasErrors('sort');
});
