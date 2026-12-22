<?php

namespace App\Http\Controllers\Auth;

use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse;
use Symfony\Component\HttpFoundation\Response;

class RoleBasedLoginResponse implements LoginResponse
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
