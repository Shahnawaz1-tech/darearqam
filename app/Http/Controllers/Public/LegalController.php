<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\SiteContent;
use App\Support\Homepage\PublicTenant;
use App\Support\PublicSeo;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function privacy(SiteContent $content): Response
    {
        return $this->page($content, 'privacy', __('Privacy policy'));
    }

    public function terms(SiteContent $content): Response
    {
        return $this->page($content, 'terms', __('Terms of service'));
    }

    private function page(SiteContent $content, string $document, string $title): Response
    {
        $site = $content->all();

        // Never publish a placeholder: the page exists only once approved text does.
        abort_if(array_filter($site[$document]) === [], 404);

        return Inertia::render('legal', [
            'document' => $document,
            'site' => $site,
            'hasSchoolWebsite' => PublicTenant::configured() !== null,
            'seo' => PublicSeo::for($document, $title, $title),
        ]);
    }
}
