<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate-limit response for public forms. Inertia submissions get an inline form
 * error; every other client keeps the standard 429.
 */
final class FormThrottle
{
    public static function response(string $field): Closure
    {
        return function (Request $request, array $headers) use ($field): Response {
            $message = __('Too many attempts. Please try again in :seconds seconds.', [
                'seconds' => $headers['Retry-After'] ?? 60,
            ]);

            return $request->header('X-Inertia')
                ? back()->withErrors([$field => $message])->withHeaders($headers)
                : response($message, 429, $headers);
        };
    }
}
