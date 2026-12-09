<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Enums\RegistrationAccountType;
use App\Http\Controllers\Auth\RegisteredPendingResponse;
use App\Http\Controllers\Auth\RoleBasedLoginResponse;
use App\Models\User;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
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
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        $this->app->singleton(\Laravel\Fortify\Contracts\RegisterResponse::class, RegisteredPendingResponse::class);
        $this->app->singleton(\Laravel\Fortify\Contracts\LoginResponse::class, RoleBasedLoginResponse::class);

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
                throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'Your registration is awaiting administrator approval.']);
            }
            if ($user->registration_status === 'rejected') {
                throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'This registration was not approved. Contact the school office for assistance.']);
            }
            if ($user->registration_status === 'suspended' || ! $user->is_active) {
                throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'This account is suspended or inactive. Contact the school office for assistance.']);
            }

            $madrasa = app(TenantContext::class)->current();

            if ($madrasa !== null && (int) $user->madrasa_id !== (int) $madrasa->getKey()) {
                return null;
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::registerView(fn (Request $request) => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'accountTypes' => RegistrationAccountType::values(),
            'tenants' => Tenant::query()->orderBy('name')->get(['id', 'name']),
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

            return Limit::perMinute(5)->by($throttleKey);
        });

    }
}
