<?php

namespace App\Http\Controllers\Auth;

use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * One response for a sent link, an unknown email and a throttled account, so
 * the forgot-password form cannot be used to discover who has an account.
 */
class NeutralPasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function __construct(public string $status = '') {}

    public function toResponse($request): Response
    {
        $message = __('If an account exists for that email address, we have sent a password reset link.');

        return $request->wantsJson()
            ? response()->json(['message' => $message])
            : back()->with('status', $message);
    }
}
