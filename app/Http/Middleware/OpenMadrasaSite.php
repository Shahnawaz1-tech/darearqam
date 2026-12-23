<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Homepage\PublicTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chooses the madrasa for /m/{site}, and hides sites that are not open. */
class OpenMadrasaSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $madrasa = Tenant::query()->where('slug', (string) $route->parameter('site'))->first();

        abort_if($madrasa === null, 404);
        abort_unless(PublicTenant::isOpen($madrasa) || PublicTenant::canPreview($request, $madrasa), 404);

        PublicTenant::choose($request, $madrasa);
        // The pages are shared with /madrasa, whose addresses have no {site}.
        $route->forgetParameter('site');

        return $next($request);
    }
}
