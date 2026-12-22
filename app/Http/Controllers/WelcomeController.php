<?php

namespace App\Http\Controllers;

use App\Models\MadrasaClass;
use App\Models\PositionHolder;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\MadrasaSite;
use App\Support\Homepage\PublicTenant;
use App\Support\PublicSeo;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    public function __invoke(Request $request, MadrasaSite $site): Response|RedirectResponse
    {
        // Signed-in people go to their dashboard. Website editors can ask for a preview.
        if ($request->user() && ! ($request->boolean('preview') && $this->canPreview($request))) {
            return to_route('dashboard');
        }

        $tenantId = config('madrasa.public_tenant_id');
        $tenantId = is_numeric($tenantId) && (int) $tenantId > 0 ? (int) $tenantId : null;

        $stats = ['students' => 0, 'teachers' => 0, 'classes' => 0, 'depts' => 0];
        $departments = collect();
        $positionHolders = collect();

        if ($tenantId !== null) {
            $classQuery = MadrasaClass::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('is_active', true);
            $departments = (clone $classQuery)
                ->select('type')
                ->selectRaw('COUNT(*) as class_count')
                ->groupBy('type')
                ->orderBy('type')
                ->get()
                ->map(fn (MadrasaClass $class): array => [
                    'type' => $class->type,
                    'classCount' => (int) $class->class_count,
                ]);

            $stats = [
                'students' => Student::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)->whereNull('deleted_at')->where('status', 'active')->count(),
                'teachers' => DB::table('tenant_user')
                    ->where('tenant_id', $tenantId)->where('role', 'staff')->count(),
                'classes' => (clone $classQuery)->count(),
                'depts' => $departments->count(),
            ];

            $positionHolders = PositionHolder::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)->where('is_published', true)
                ->orderByDesc('is_featured')->orderBy('rank')->limit(4)
                ->get()->map(fn (PositionHolder $holder): array => $holder->toPublicArray());
        }

        $tenant = PublicTenant::find();
        [$chrome, $sections] = $tenant === null
            ? [$site->chrome(null), []]
            : PublicTenant::run($tenant, fn (): array => [$site->chrome($tenant), $site->home($tenant, $stats)]);

        // "/" and "/madrasa" can be the same page; search engines get one address.
        $path = PublicTenant::isHomepage() ? '/' : 'madrasa';
        $seo = PublicSeo::for($path, $chrome['name'], $chrome['intro'] ?: $chrome['name']);
        foreach ($sections as $section) {
            $image = $section['key'] === 'hero' ? ($section['data']->slides[0]['image'] ?? null) : null;
            if ($image) {
                $seo['image'] = rtrim((string) config('app.url'), '/').$image;
            }
        }

        return Inertia::render('welcome', [
            'stats' => $stats,
            'departments' => $departments->values(),
            'positionHolders' => $positionHolders->values(),
            'site' => $chrome,
            'sections' => $sections,
            'seo' => $seo,
        ]);
    }

    private function canPreview(Request $request): bool
    {
        $membership = app(TenantContext::class)->current();

        return $membership !== null
            && (int) $membership->getKey() === (int) config('madrasa.public_tenant_id')
            && in_array($membership->pivot->role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true);
    }
}
