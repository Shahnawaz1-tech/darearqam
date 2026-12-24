<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password
            && ! $request->routeIs('security.edit', 'user-password.update', 'logout', 'verification.*')) {
            return redirect()->route('security.edit')->with('status', __('Please change your temporary password before continuing.'));
        }

        return $next($request);
    }
}
