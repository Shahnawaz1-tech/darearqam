<?php

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TwoFactorChangedNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    Notification::fake();
    $this->user = User::factory()->create(['email' => 'amina@example.com']);
});

/** What the app on the phone shows now. */
function phoneCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt($user->fresh()->two_factor_secret));
}

function wrongCode(User $user): string
{
    $right = phoneCode($user);

    return $right === '123456' ? '654321' : '123456';
}

/** Goes through the whole set-up, as the page does. */
function setUpTwoFactor(User $user): User
{
    test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    test()->post(route('two-factor.enable'))->assertSessionHasNoErrors();
    test()->post(route('two-factor.confirm'), ['code' => phoneCode($user)])->assertSessionHasNoErrors();
    // The app does not take the same code twice, and a test is faster than the next one.
    cache()->flush();

    return $user->fresh();
}

function signIn(): void
{
    auth()->logout();
    test()->flushSession();
    test()->post(route('login.store'), ['email' => 'amina@example.com', 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    test()->assertGuest();
}

test('the page and the secrets need the password again', function () {
    $this->actingAs($this->user);
    foreach (['two-factor.show', 'two-factor.qr-code', 'two-factor.secret-key', 'two-factor.recovery-codes'] as $name) {
        $this->get(route($name))->assertRedirect(route('password.confirm'));
    }
    $this->post(route('two-factor.enable'))->assertRedirect(route('password.confirm'));
    $this->delete(route('two-factor.disable'))->assertRedirect(route('password.confirm'));
    expect($this->user->fresh()->two_factor_secret)->toBeNull();

    auth()->logout();
    $this->get(route('two-factor.show'))->assertRedirect(route('login'));
});

test('it is on only after a right code from the phone', function () {
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('two-factor.show'))->assertInertia(fn (Assert $page) => $page->component('settings/two-factor')
        ->where('enabled', false)->where('started', false)->where('needed', false)->where('platform', false));
    $this->post(route('two-factor.enable'));
    $this->post(route('two-factor.confirm'), ['code' => wrongCode($this->user)])->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');
    expect($this->user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    Notification::assertNothingSent();

    $page = $this->get(route('two-factor.show'))->assertInertia(fn (Assert $page) => $page->where('started', true)->where('enabled', false));
    expect($page->getContent())->not->toContain(decrypt($this->user->fresh()->two_factor_secret));

    $this->post(route('two-factor.confirm'), ['code' => phoneCode($this->user)])->assertSessionHasNoErrors();
    expect($this->user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    Notification::assertSentTo($this->user, TwoFactorChangedNotification::class, fn ($notice) => $notice->on);
    $this->getJson(route('two-factor.recovery-codes'))->assertOk()->assertJsonCount(8);
    // An ordinary account is nobody's business on the platform.
    expect(PlatformAuditLog::query()->exists())->toBeFalse();
});

test('a half-finished set-up does not lock anyone out and can be given up quietly', function () {
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])->post(route('two-factor.enable'));
    auth()->logout();
    $this->post(route('login.store'), ['email' => 'amina@example.com', 'password' => 'password']);
    $this->assertAuthenticatedAs($this->user);

    $this->withSession(['auth.password_confirmed_at' => time()])->delete(route('two-factor.disable'));
    expect($this->user->fresh()->two_factor_secret)->toBeNull();
    Notification::assertNothingSent();
});

test('the password alone does not sign in any more', function () {
    $user = setUpTwoFactor($this->user);
    signIn();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->get(route('two-factor.login'))->assertInertia(fn (Assert $page) => $page->component('auth/two-factor-challenge'));
    $this->post(route('two-factor.login.store'), ['code' => wrongCode($user)])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['code' => phoneCode($user)])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

test('nobody reaches the second step without the first', function () {
    setUpTwoFactor($this->user);
    auth()->logout();
    $this->flushSession();
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => 'amina@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
});

test('a recovery code signs in once', function () {
    $user = setUpTwoFactor($this->user);
    $code = $user->recoveryCodes()[0];
    signIn();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'not-a-code'])->assertSessionHasErrors('recovery_code');
    $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);

    signIn();
    $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

test('codes cannot be tried without end, also from another network', function () {
    $user = setUpTwoFactor($this->user);
    signIn();
    foreach (range(1, 5) as $try) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$try}"])
            ->post(route('two-factor.login.store'), ['code' => wrongCode($user)])->assertSessionHasErrors('code');
        // Signing in with the password again gives no new tries.
        signIn();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->post(route('two-factor.login.store'), ['code' => phoneCode($user)])->assertStatus(429);
    $this->assertGuest();
});

test('switching it off is told to the holder', function () {
    $user = setUpTwoFactor($this->user);
    $this->delete(route('two-factor.disable'))->assertSessionHasNoErrors();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    Notification::assertSentTo($user, TwoFactorChangedNotification::class, fn ($notice) => ! $notice->on);

    auth()->logout();
    $this->post(route('login.store'), ['email' => 'amina@example.com', 'password' => 'password']);
    $this->assertAuthenticatedAs($user);
});

test('for the platform’s people both are logged, and staff are told that they need it', function () {
    $this->user->forceFill(['platform_role' => 'support'])->save();
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('two-factor.show'))->assertInertia(fn (Assert $page) => $page->where('needed', true)->where('platform', true));
    setUpTwoFactor($this->user);
    $this->get(route('platform.home'))->assertOk();
    $this->delete(route('two-factor.disable'));

    expect(PlatformAuditLog::query()->orderBy('id')->pluck('action')->all())->toBe(['two_factor_on', 'two_factor_off']);
    $this->get(route('platform.home'))->assertRedirect(route('two-factor.show'));
});

test('people of a madrasa may use it too, whatever their work', function (string $role) {
    $madrasa = Tenant::create(['name' => 'North Madrasa']);
    $madrasa->users()->attach($this->user->id, ['role' => $role]);
    expect(setUpTwoFactor($this->user)->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $this->get(route('two-factor.show'))->assertOk();
})->with([Tenant::ROLE_OWNER, Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT]);

test('the secret and the codes never leave with a page', function () {
    $user = setUpTwoFactor($this->user);

    expect($user->toArray())->not->toHaveKeys(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'])
        ->and($user->getRawOriginal('two_factor_secret'))->not->toContain(decrypt($user->two_factor_secret));
});

test('the server can let someone back in who lost everything', function () {
    $user = setUpTwoFactor($this->user);
    $this->artisan('two-factor:off', ['email' => 'nobody@example.com'])->assertFailed();
    $this->artisan('two-factor:off', ['email' => 'amina@example.com'])
        ->expectsConfirmation('Are you sure this person is really the holder of amina@example.com?', 'no')->assertFailed();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $this->artisan('two-factor:off', ['email' => 'amina@example.com'])
        ->expectsConfirmation('Are you sure this person is really the holder of amina@example.com?', 'yes')->assertSuccessful();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('the migration is not undone while an account relies on it', function () {
    setUpTwoFactor($this->user);
    $migration = require database_path('migrations/2028_01_08_000001_add_platform_roles_and_two_factor.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class)
        ->and(Schema::hasColumn('users', 'two_factor_secret'))->toBeTrue();
});
