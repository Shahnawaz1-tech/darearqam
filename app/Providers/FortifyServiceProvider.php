<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Enums\RegistrationAccountType;
use App\Http\Controllers\Auth\NeutralPasswordResetLinkResponse;
use App\Http\Controllers\Auth\RegisteredPendingResponse;
use App\Http\Controllers\Auth\RoleBasedLoginResponse;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Services\TwoFactorNotices;
use App\Support\FormThrottle;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        VerifyEmail::createUrlUsing(static function (User $user): string {
            $relativeUrl = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                [
                    'id' => $user->getKey(),
                    'hash' => sha1($user->getEmailForVerification()),
                ],
                absolute: false,
            );

            return URL::to($relativeUrl);
        });

        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configurePasswordReset();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        $this->app->singleton(RegisterResponse::class, RegisteredPendingResponse::class);
        $this->app->singleton(LoginResponse::class, RoleBasedLoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, RoleBasedLoginResponse::class);
        Event::listen(TwoFactorAuthenticationConfirmed::class, [TwoFactorNotices::class, 'switchedOn']);
        Event::listen(TwoFactorAuthenticationDisabled::class, [TwoFactorNotices::class, 'switchedOff']);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = $request->input('email');
            $password = $request->input('password');

            if (! is_string($email) || ! is_string($password)) {
                return null;
            }

            $user = User::query()
                ->where('email', Str::lower($email))
                ->first();

            if ($user === null || ! Hash::check($password, $user->password)) {
                return null;
            }

            if ($user->registration_status === 'pending') {
                throw ValidationException::withMessages(['email' => __('Your registration is awaiting administrator approval.')]);
            }
            if ($user->registration_status === 'rejected') {
                throw ValidationException::withMessages(['email' => __('This registration was not approved. Contact the school office for assistance.')]);
            }
            if ($user->registration_status === 'suspended' || ! $user->is_active) {
                throw ValidationException::withMessages(['email' => __('This account is suspended or inactive. Contact the school office for assistance.')]);
            }

            $madrasa = app(TenantContext::class)->current();

            if ($madrasa !== null && (int) $user->madrasa_id !== (int) $madrasa->getKey()) {
                return null;
            }

            // Told only after the right password, so it does not reveal who has an account.
            if (! $this->belongsHere($user)) {
                throw ValidationException::withMessages(['email' => __('This login does not belong to this madrasa. Sign in at the address of your own madrasa.')]);
            }

            return $user;
        });
    }

    /**
     * Forgot password must not reveal whether an account exists, and must not
     * be usable to send unlimited mail from one address.
     */
    private function configurePasswordReset(): void
    {
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, NeutralPasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, NeutralPasswordResetLinkResponse::class);

        $this->app->booted(function (): void {
            // Name lookups for package routes are only built after boot.
            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->getByName('password.email')?->middleware('throttle:password-email');
        });
    }

    /** At a madrasa's own address: its people, and whoever it has invited. */
    private function belongsHere(User $user): bool
    {
        $madrasa = MadrasaHost::current();

        return $madrasa === null
            || $user->tenants()->whereKey($madrasa->getKey())->exists()
            || TenantInvitation::query()->forUser($user)->pending()->where('tenant_id', $madrasa->getKey())->exists();
    }

    /** @return array{name: string, slug: string|null}|null */
    private function registrationMadrasa(Request $request): ?array
    {
        $code = $request->query('madrasa');
        $madrasa = MadrasaHost::current() ?? (is_string($code)
            ? Tenant::query()->where('slug', mb_strtolower($code))->first()
            : PublicTenant::find());

        return $madrasa?->status === Tenant::STATUS_ACTIVE ? ['name' => $madrasa->name, 'slug' => $madrasa->slug] : null;
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::registerView(fn (Request $request) => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'accountTypes' => RegistrationAccountType::values(),
            // Only the madrasa named in the link is shown, never a list of customers.
            'madrasa' => $this->registrationMadrasa($request),
        ]));

        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey)->response(FormThrottle::response('email'));
        });

        // Counted for the account whose password was right, so changing networks does not help.
        RateLimiter::for('two-factor', function (Request $request): array {
            $account = $request->session()->get('login.id') ?? $request->ip();

            return [
                Limit::perMinute(5)->by('minute|'.$account)->response(FormThrottle::response('code')),
                Limit::perHour(30)->by('hour|'.$account)->response(FormThrottle::response('code')),
            ];
        });

        RateLimiter::for('password-email', fn (Request $request) => Limit::perMinute(6)
            ->by((string) $request->ip())
            ->response(FormThrottle::response('email')));

        RateLimiter::for('madrasa-application', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:'.$request->ip())->response(FormThrottle::response('email')),
            Limit::perHour(20)->by('hour:'.$request->ip())->response(FormThrottle::response('email')),
        ]);

        RateLimiter::for('demo-request', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:'.$request->ip())->response(FormThrottle::response('form')),
            Limit::perHour(20)->by('hour:'.$request->ip())->response(FormThrottle::response('form')),
        ]);

    }
}
