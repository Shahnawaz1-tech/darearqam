<?php

namespace App\Http\Controllers;

use App\Models\MadrasaClass;
use App\Models\PositionHolder;
use App\Models\Student;
use App\Services\MadrasaSite;
use App\Support\Homepage\PublicTenant;
use App\Support\PublicSeo;
use App\Tenancy\MadrasaHost;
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
        // A madrasa's own address (/m/...) is open to everyone, signed in or not.
        $tenant = PublicTenant::find();
        $onOwnAddress = PublicTenant::base() !== '/madrasa';
        if ($request->user() && ! $onOwnAddress
            && ! ($request->boolean('preview') && $tenant !== null && PublicTenant::canPreview($request, $tenant))) {
            return to_route('dashboard');
        }

        // Its people still work at this address while the website is closed.
        if ($tenant === null && MadrasaHost::current() !== null) {
            return to_route('login');
        }

        $tenantId = $tenant?->id;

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

        [$chrome, $sections] = $tenant === null
            ? [$site->chrome(null), []]
            : PublicTenant::run($tenant, fn (): array => [$site->chrome($tenant), $site->home($tenant, $stats)]);

        // Several addresses can show the same page; search engines get one.
        $path = $tenant === null ? 'madrasa' : PublicTenant::canonicalPath($tenant);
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
}
