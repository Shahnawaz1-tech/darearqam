<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WelcomeController;
use App\Services\MadrasaSite;
use App\Services\SiteContent;
use App\Support\Homepage\PublicTenant;
use App\Support\PublicSeo;
use App\Tenancy\MadrasaHost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /** "/": the configured madrasa's own website, otherwise the software page. */
    public function __invoke(Request $request, SiteContent $content): Response|RedirectResponse
    {
        if (PublicTenant::isHomepage() || MadrasaHost::current() !== null) {
            return app(WelcomeController::class)($request, app(MadrasaSite::class));
        }

        return $this->product($request, $content);
    }

    /** "/software": the software sales page, reachable in either case. */
    public function product(Request $request, SiteContent $content): Response|RedirectResponse
    {
        if ($request->user()) {
            return to_route('dashboard');
        }

        $site = $content->all();

        return Inertia::render('landing', [
            'site' => $site,
            'hasSchoolWebsite' => PublicTenant::configured() !== null,
            'seo' => PublicSeo::for(
                PublicTenant::isHomepage() ? 'software' : '/',
                __('Madrasa Management Software'),
                __('Manage students, admissions, attendance, Hifz progress, fees and daily madrasa operations in one place, in English and Urdu.'),
            ),
        ]);
    }
}
