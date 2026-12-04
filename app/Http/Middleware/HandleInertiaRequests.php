<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\LocaleManager;
use App\Support\NavigationPermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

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
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $tenantContext = app(TenantContext::class);
        $locales = app(LocaleManager::class);
        $locale = $locales->resolve($request);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => [
                'current' => $locale,
                'direction' => $locales->isRtl($locale) ? 'rtl' : 'ltr',
                'supported' => LocaleManager::SUPPORTED,
            ],
            'auth' => [
                'user' => $request->user()?->makeVisible('phone'),
                'is_platform_admin' => (bool) $request->user()?->isPlatformAdmin(),
                // UI capabilities for navigation; routes still authorize server-side.
                'can' => app(NavigationPermissions::class)->for($request->user()),
            ],
            'flash' => [
                'contact_success' => $request->session()->get('contact_success'),
                'contact_error'   => $request->session()->get('contact_error'),
                'result_data'     => $request->session()->get('result_data'),
                'result_error'    => $request->session()->get('result_error'),
                'registration_verified' => $request->session()->get('registration_verified'),
                'wifaq_data'      => $request->session()->get('wifaq_data'),
                'wifaq_error'     => $request->session()->get('wifaq_error'),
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
                        'logo_url' => $tenantContext->current()->logo_path
                            ? '/storage/'.ltrim($tenantContext->current()->logo_path, '/')
                            : '/madrasa-logo.png',
                    ]
                    : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
