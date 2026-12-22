<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $accountIsDisabled = $user !== null
            && array_key_exists('is_active', $user->getAttributes())
            && $user->is_active === false;
        $accountIsUnapproved = $user !== null
            && in_array($user->registration_status, ['pending', 'rejected', 'suspended'], true);

        if (($accountIsDisabled || $accountIsUnapproved) && ! $request->routeIs('logout')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $user?->registration_status === 'pending'
                ? __('Your registration is awaiting administrator approval.')
                : __('This account is disabled.')]);
        }

        return $next($request);
    }
}
