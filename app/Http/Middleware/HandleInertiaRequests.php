<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Support\Homepage\PublicTenant;
use App\Support\LocaleManager;
use App\Support\NavigationPermissions;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * A page that refreshes itself every minute only reads. If it saved the
     * session too, it could use up or overwrite the answer to something the
     * person saves at the same moment, and an error would never be seen.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if ($request->isMethod('GET') && $request->headers->has('X-Refresh')) {
            // StartSession does not save the session of such a request.
            $request->attributes->set('precognitive', true);
        }

        return $response;
    }

    /**
     * Whether the trial or plan is ending. Only the people who can act on it are
     * told in advance; everyone is told once changes stop.
     *
     * @return array{state: string, trial: bool, cancelled: bool, ends_on: string|null, days_left: int|null, read_only_from: string|null}|null
     */
    private function access(Tenant $tenant): ?array
    {
        $state = $tenant->accessState();
        $days = $tenant->daysLeft();
        $manages = in_array($tenant->pivot->role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true);

        if ($days === null || ($state !== Tenant::ACCESS_READ_ONLY && (! $manages || $days > 7))) {
            return null;
        }

        return [
            'state' => $state,
            'trial' => (bool) $tenant->is_trial,
            'cancelled' => $tenant->lastSubscription?->state === Subscription::CANCELLED,
            'ends_on' => $tenant->access_ends_on?->toDateString(),
            'days_left' => $days,
            'read_only_from' => $tenant->graceEndsOn()?->addDay()->toDateString(),
        ];
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $tenantContext = app(TenantContext::class);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'direction' => LocaleManager::direction(app()->getLocale()),
            'supportedLocales' => collect(LocaleManager::LOCALES)
                ->map(fn (array $locale, string $value): array => ['value' => $value, ...$locale])
                ->values(),
            'auth' => [
                'user' => $request->user()?->makeVisible('phone'),
                'is_platform_admin' => (bool) $request->user()?->isPlatformAdmin(),
                'can' => app(NavigationPermissions::class)->for($request->user()),
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'receipt' => $request->session()->get('receipt'),
                'scan' => $request->session()->get('scan'),
                'demo_success' => $request->session()->get('demo_success'),
                'contact_success' => $request->session()->get('contact_success'),
                'contact_error' => $request->session()->get('contact_error'),
                'result_data' => $request->session()->get('result_data'),
                'result_error' => $request->session()->get('result_error'),
                'wifaq_data' => $request->session()->get('wifaq_data'),
                'wifaq_error' => $request->session()->get('wifaq_error'),
            ],
            'tenancy' => fn (): array => [
                'tenants' => $tenantContext->tenants()
                    ->map(fn (Tenant $tenant): array => [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                        'role' => $tenant->pivot->role,
                    ])
                    ->values(),
                'current' => $tenantContext->current()
                    ? [
                        'id' => $tenantContext->current()->id,
                        'name' => $tenantContext->current()->name,
                        'role' => $tenantContext->current()->pivot->role,
                        'logo_url' => $tenantContext->current()->logoUrl(),
                        'access' => $this->access($tenantContext->current()),
                    ]
                    : null,
            ],
            // The madrasa whose own address this is, known also before signing in.
            'madrasaHost' => ($madrasa = MadrasaHost::current()) === null
                ? null
                : ['name' => $madrasa->name, 'logo_url' => $madrasa->logoUrl(), 'website' => PublicTenant::isOpen($madrasa)],
            'pendingInvitations' => fn (): int => $request->user()
                ? TenantInvitation::query()->forUser($request->user())->pending()->count()
                : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
