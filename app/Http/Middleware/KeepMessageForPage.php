<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * The answer to a save ("saved", or why it was refused) waits in the session for the page that
 * follows. Everything else a page asks for by itself, such as the bell, a search or a photo, used
 * it up when it came in between, and the person saw nothing. It covers every answer that is not a
 * page, so a new one is right without doing anything.
 *
 * Such a request does not write the session at all unless it changed something in it. Keeping
 * the message would not be enough: two requests at the same moment each write the whole session,
 * and the one that began first would put back the session from before the save.
 */
class KeepMessageForPage
{
    private const RENEWED = 'renewed_at';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Store $session */
        $session = $request->session();
        // A page fetched ahead is shown later, or never, so the message is not for it.
        $waiting = $request->prefetch() ? $this->takeOut($session) : [];
        $before = $this->content($session);

        $response = $next($request);

        if (! $request->headers->has('X-Refresh') && ! $request->prefetch() && $this->isPage($response)) {
            return $response;
        }

        $changed = $this->content($session) !== $before || $session->get('_flash.new', []) !== [];

        if ($this->isDue($request, $session) || $changed) {
            $session->reflash();
            foreach ($waiting as $key => $value) {
                $session->flash($key, $value);
            }
        } else {
            // StartSession does not save the session of such a request.
            $request->attributes->set('precognitive', true);
        }

        return $response;
    }

    /** What a person reads, or is sent on to. An error is not: a photo that is gone answers with one too. */
    private function isPage(Response $response): bool
    {
        return $response->headers->has('Location')
            || ($response->isSuccessful() && ($response->headers->has('X-Inertia')
                || str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')));
    }

    /**
     * The session without its messages and the address of the last page.
     *
     * @return array{string, array<string, mixed>}
     */
    private function content(Store $session): array
    {
        $data = $session->all();
        Arr::forget($data, ['_flash', '_previous', ...$session->get('_flash.old', []), ...$session->get('_flash.new', [])]);

        return [$session->getId(), $data];
    }

    /** @return array<string, mixed> */
    private function takeOut(Store $session): array
    {
        $messages = [];
        foreach ($session->get('_flash.old', []) as $key) {
            $messages[$key] = $session->pull($key);
        }

        return $messages;
    }

    /**
     * An open page keeps its person signed in, because the bell asks all day: so the session is
     * still saved now and then. A page that refreshes itself (X-Refresh) never did that.
     */
    private function isDue(Request $request, Store $session): bool
    {
        $now = now()->getTimestamp();

        if ($request->headers->has('X-Refresh') || $now - (int) $session->get(self::RENEWED, 0) < (int) config('session.lifetime') * 60 / 4) {
            return false;
        }

        $session->put(self::RENEWED, $now);

        return true;
    }
}
