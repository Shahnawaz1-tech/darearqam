<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\SiteContent;
use App\Support\PublicSeo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, SiteContent $content): Response|RedirectResponse
    {
        if ($request->user()) {
            return to_route('dashboard');
        }

        $site = $content->all();

        return Inertia::render('landing', [
            'site' => $site,
            'hasSchoolWebsite' => is_numeric(config('madrasa.public_tenant_id')),
            'seo' => PublicSeo::for(
                '/',
                __('Madrasa Management Software'),
                __('Manage students, admissions, attendance, Hifz progress, fees and daily madrasa operations in one place, in English and Urdu.'),
            ),
        ]);
    }
}
