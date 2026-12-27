<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * What a person reads when the software says no. Laravel shows the reason only to a
 * developer; on a public server it would be a bare "Unprocessable Content" in English.
 */
final class RefusedRequest
{
    /** Whoever pressed a button stays on the page, with what was filled in, and reads the reason there. */
    public static function answer(Response $response, Throwable $e, Request $request): Response
    {
        $refused = $e instanceof HttpExceptionInterface && $e->getStatusCode() >= 400 && $e->getStatusCode() < 500;

        return $refused && $request->headers->has('X-Inertia') && ! $request->isMethod('GET') && $request->hasSession()
            ? back(303)->withErrors(['refused' => self::reason($e)])
            : $response;
    }

    /** Our own words where we gave some; never those of the framework, which name models and routes. */
    public static function reason(Throwable $e): string
    {
        if (self::isOurs($e)) {
            return $e->getMessage();
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

        return match (true) {
            in_array($status, [401, 403], true) => __('You may not open or change this.'),
            $status === 404 => __('This was not found. It may have been removed, or the address is wrong.'),
            $status === 413 => __('The file is too large.'),
            $status === 419 => __('This page was open for too long. Load it again, then repeat your last step.'),
            $status === 429 => __('Too many tries. Wait a minute, then try again.'),
            $status === 503 => __('We are working on the site. Please come back in a few minutes.'),
            $status >= 500 => __('Something went wrong on our side. Please try again in a moment.'),
            default => __('This did not work. Load the page again, then try once more.'),
        };
    }

    private static function isOurs(Throwable $e): bool
    {
        $before = $e->getPrevious();

        return $e->getMessage() !== '' && match (true) {
            $before instanceof AuthorizationException => $e->getMessage() !== (new AuthorizationException)->getMessage(),
            $before !== null => false,
            $e::class === NotFoundHttpException::class => ! str_starts_with($e->getMessage(), 'The route '),
            default => $e::class === HttpException::class && $e->getStatusCode() < 500,
        };
    }
}
