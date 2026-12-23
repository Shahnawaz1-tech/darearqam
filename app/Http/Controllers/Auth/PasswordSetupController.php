<?php

namespace App\Http\Controllers\Auth;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PasswordSetupLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A new parent, student or teacher chooses their first password. */
class PasswordSetupController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request, int $user, PasswordSetupLink $links): Response
    {
        $account = $this->account($request, $user, $links);

        // An old, used, or changed link says the same thing, and nothing about the account.
        return Inertia::render('auth/set-password', [
            'email' => $account?->email,
            'action' => $account === null ? null : $request->getRequestUri(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request, int $user, PasswordSetupLink $links): RedirectResponse
    {
        $data = $request->validate(['password' => $this->passwordRules()]);

        DB::transaction(function () use ($request, $user, $links, $data): void {
            User::query()->whereKey($user)->lockForUpdate()->first();
            $account = $this->account($request, $user, $links);

            if ($account === null) {
                throw ValidationException::withMessages(['password' => __('This link has expired or was already used. Ask the madrasa office for a new one.')]);
            }

            $account->forceFill([
                'password' => $data['password'],
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();
        });

        return to_route('login')->with('status', __('Your password is saved. You can sign in now.'));
    }

    private function account(Request $request, int $user, PasswordSetupLink $links): ?User
    {
        $account = $request->hasValidSignature(absolute: false) ? User::query()->find($user) : null;

        return $account !== null && $links->isValid($account, $request->query('key')) ? $account : null;
    }
}
