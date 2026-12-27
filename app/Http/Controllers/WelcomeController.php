<?php

namespace App\Http\Controllers;

use App\Models\MadrasaClass;
use App\Models\PositionHolder;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\MadrasaSite;
use App\Support\Homepage\PublicTenant;
use App\Support\PublicSeo;
use App\Tenancy\MadrasaHost;
use App\Tenancy\PlatformDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        [$stats, $departments, $positionHolders] = [['students' => 0, 'teachers' => 0, 'classes' => 0, 'depts' => 0], collect(), collect()];

        if ($tenant === null) {
            [$chrome, $sections] = [$site->chrome(null), []];
        } else {
            // The visitor has no madrasa of their own, so its records are only open inside here.
            [$stats, $departments, $positionHolders, $chrome, $sections] = PublicTenant::run($tenant, function () use ($tenant, $site): array {
                $figures = $this->figures($tenant);

                return [...$figures, $site->chrome($tenant), $site->home($tenant, $figures[0])];
            });
        }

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

    /** @return array{array{students: int, teachers: int, classes: int, depts: int}, Collection<int, array{type: string, classCount: int}>, Collection<int, covariant array<string, mixed>>} */
    private function figures(Tenant $madrasa): array
    {
        $classes = MadrasaClass::withoutGlobalScopes()->where('tenant_id', $madrasa->id)->where('is_active', true);
        $departments = (clone $classes)
            ->select('type')
            ->selectRaw('COUNT(*) as class_count')
            ->groupBy('type')
            ->orderBy('type')
            ->get()->toBase()
            ->map(fn (MadrasaClass $class): array => [
                'type' => $class->type,
                'classCount' => (int) $class->class_count,
            ]);

        return [
            [
                'students' => Student::withoutGlobalScopes()
                    ->where('tenant_id', $madrasa->id)->whereNull('deleted_at')->where('status', 'active')->count(),
                'teachers' => PlatformDatabase::table('tenant_user')
                    ->where('tenant_id', $madrasa->id)->where('role', 'staff')->count(),
                'classes' => (clone $classes)->count(),
                'depts' => $departments->count(),
            ],
            $departments,
            PositionHolder::withoutGlobalScopes()
                ->where('tenant_id', $madrasa->id)->where('is_published', true)
                ->orderByDesc('is_featured')->orderBy('rank')->limit(4)
                ->get()->toBase()->map(fn (PositionHolder $holder): array => $holder->toPublicArray()),
        ];
    }
}
