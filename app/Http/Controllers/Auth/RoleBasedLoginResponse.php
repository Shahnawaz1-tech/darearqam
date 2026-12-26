<?php

namespace App\Http\Controllers\Auth;

use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Symfony\Component\HttpFoundation\Response;

/** Where someone goes after signing in, with or without a second step. */
class RoleBasedLoginResponse implements LoginResponse, TwoFactorLoginResponse
{
    public function toResponse($request): Response
    {
        if ($request instanceof Request && $request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $user = $request->user();
        if ($user instanceof User && TenantInvitation::query()->forUser($user)->pending()->exists()) {
            return redirect()->route('invitations.index');
        }

        return redirect()->route('dashboard');
    }
}
