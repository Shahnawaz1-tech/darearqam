<?php

namespace App\Http\Controllers\Auth;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MadrasaLifecycle;
use App\Services\SubscriptionSettings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** A new madrasa applies. Nothing opens until the platform owner approves. */
class MadrasaApplicationController extends Controller
{
    use PasswordValidationRules;

    public function create(SubscriptionSettings $settings): Response
    {
        return Inertia::render('auth/register-madrasa', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'trialDays' => $settings->get()['trial_days'],
        ]);
    }

    public function store(Request $request, MadrasaLifecycle $lifecycle): RedirectResponse
    {
        // People never see this field; form-filling programs usually fill it.
        if ($request->filled('website')) {
            return to_route('registration.success');
        }

        $data = $request->validate([
            'madrasa_name' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['required', 'string', 'max:32'],
            'password' => $this->passwordRules(),
        ]);

        $user = DB::transaction(function () use ($data, $lifecycle): User {
            $user = new User([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'],
                'password' => $data['password'],
            ]);
            $user->is_active = true;
            $user->registration_status = 'pending';
            $user->registration_role = Tenant::ROLE_OWNER;
            $user->save();

            $madrasa = $lifecycle->apply($user, [
                'name' => $data['madrasa_name'],
                'city' => $data['city'],
                'contact_phone' => $data['phone'],
                'contact_email' => $user->email,
            ]);
            $user->forceFill(['registration_tenant_id' => $madrasa->id])->save();

            return $user;
        });

        try {
            event(new Registered($user));
        } catch (Throwable $exception) {
            // The application is saved; the verification mail can be sent again later.
            report($exception);
        }

        return to_route('registration.success');
    }
}
