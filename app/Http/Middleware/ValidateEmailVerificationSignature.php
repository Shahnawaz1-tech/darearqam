<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateEmailVerificationSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $validAbsoluteSignature = $request->hasValidSignatureWhileIgnoring([], true);
        $validRelativeSignature = $request->hasValidSignatureWhileIgnoring([], false);

        abort_unless($validAbsoluteSignature || $validRelativeSignature, 403);

        return $next($request);
    }
}
