<?php

namespace App\Http\Middleware;

use App\Support\ContentPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the browser how careful to be with every answer. It stands around everything
 * else, so error pages have it too. An answer that brought its own rule keeps it.
 */
class SecurityHeaders
{
    private const FORM_TO = 'form_to';

    /** For the page that sends the visitor to a payment gateway with a form. */
    public static function allowFormTo(string $address): void
    {
        request()->attributes->set(self::FORM_TO, $address);
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Blade puts this word on the scripts of the page.
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        foreach ($this->headers($request, $response, $nonce) as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    /** @return array<string, string> */
    private function headers(Request $request, Response $response, string $nonce): array
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // The camera reads the QR codes for attendance. Nothing else is used.
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()',
        ];
        $https = config('security.https_only_seconds');

        if ($request->isSecure() && $https > 0 && ! app()->environment('local')) {
            $headers['Strict-Transport-Security'] = "max-age={$https}";
        }

        $policy = config('security.content_policy');

        // Not on a download: a browser would refuse to show a PDF. And not while `npm run dev` serves the scripts.
        if (in_array($policy, ['on', 'report'], true) && ! Vite::isRunningHot()
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $name = $policy === 'on' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
            $headers[$name] = ContentPolicy::for($nonce, $request->attributes->get(self::FORM_TO));
        }

        return $headers;
    }
}
