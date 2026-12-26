<?php

namespace App\Http\Middleware;

use App\Enums\PlatformRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets in the people of the platform, each to their own part (see PlatformRole).
 * Whoever is not the owner also needs two-factor sign-in: this area reaches every
 * madrasa, and a stolen password alone must not open it.
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $role = $user?->platformRole();
        abort_unless($role?->mayOpen($request->route()?->getName()) === true, 403);

        if ($role !== PlatformRole::Owner && ! $user->hasEnabledTwoFactorAuthentication()) {
            abort_unless($request->isMethod('GET'), 403);

            return redirect()->route('two-factor.show');
        }

        return $next($request);
    }
}
