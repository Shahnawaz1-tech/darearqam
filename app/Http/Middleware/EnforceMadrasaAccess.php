<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops the people of a suspended madrasa, and stops changes once its trial or
 * plan and the grace days are over. It covers every signed-in route, so a new
 * route is protected without doing anything.
 */
class EnforceMadrasaAccess
{
    /** Routes about the person or the platform, not about the madrasa's records. */
    private const ALWAYS_OPEN = [
        'logout', 'madrasa.closed', 'tenants.switch', 'tenants.store', 'invitations.*', 'platform.*',
        'profile.*', 'security.*', 'user-password.update', 'appearance.edit',
        'password.confirm*', 'password.confirmation', 'verification.*', 'locale.update',
        'two-factor.*',
    ];

    /**
     * These change no record of the madrasa: marking your own notifications as
     * read, and telling the software office that the plan is paid, or paying it.
     */
    private const OPEN_WHEN_READ_ONLY = [
        'admin.notifications.read', 'admin.notifications.mark-all-read', 'admin.plan.pay', 'admin.plan.online.*',
    ];

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $madrasa = $this->context->current();

        if ($madrasa === null || ! $this->needsSignIn($request) || $request->routeIs(...self::ALWAYS_OPEN)) {
            return $next($request);
        }

        $state = $madrasa->accessState();

        if (in_array($state, [Tenant::STATUS_ACTIVE, Tenant::ACCESS_GRACE], true)) {
            return $next($request);
        }

        if ($state === Tenant::ACCESS_READ_ONLY) {
            return $request->isMethodSafe() || $request->routeIs(...self::OPEN_WHEN_READ_ONLY)
                ? $next($request)
                : $this->refuse($request, __('The plan of this madrasa has ended, so records can be read but not changed. Ask the owner to renew it.'));
        }

        return $request->isMethodSafe() && ! $this->wantsPlainJson($request)
            ? redirect()->route('madrasa.closed')
            : $this->refuse($request, __('This madrasa is closed at the moment.'));
    }

    private function refuse(Request $request, string $message): Response
    {
        return $this->wantsPlainJson($request)
            ? response()->json(['message' => $message], 423)
            // An error, not a flash message: the form must not report that it saved.
            : back()->withErrors(['madrasa' => $message]);
    }

    private function wantsPlainJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    private function needsSignIn(Request $request): bool
    {
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:'))) {
                return true;
            }
        }

        return false;
    }
}
