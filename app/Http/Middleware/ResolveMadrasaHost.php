<?php

namespace App\Http\Middleware;

use App\Tenancy\MadrasaHost;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the madrasa whose own address was opened. It runs before everything
 * else, so a host name nobody registered gets no page, no session and no link
 * with that name in it.
 */
class ResolveMadrasaHost
{
    /** Pages of the platform. They are never served at a madrasa's address. */
    private const MAIN_ONLY = ['platform.*', 'product', 'legal.*', 'madrasa-application.*', 'demo-requests.*', 'madrasa-site.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();

        if (MadrasaHost::isMain($host)) {
            return $next($request);
        }

        $madrasa = MadrasaHost::find($host) ?? abort(404);
        MadrasaHost::choose($request, $madrasa);

        if ($request->routeIs(...self::MAIN_ONLY)) {
            abort_unless($request->isMethod('GET'), 404);

            return Inertia::location(MadrasaHost::mainUrl($request->getRequestUri()));
        }

        return $next($request);
    }
}
