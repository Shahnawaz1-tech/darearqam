<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\MadrasaSite;
use App\Services\SiteContent;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\Response;

class CrawlerController extends Controller
{
    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        foreach (['admin', 'platform', 'dashboard', 'settings', 'student', 'teacher', 'parent', 'staff', 'operator', 'offline', 'attendance', 'invitations', 'reset-password', 'email', 'verify'] as $path) {
            $lines[] = "Disallow: /{$path}";
        }
        $lines[] = 'Sitemap: '.rtrim((string) config('app.url'), '/').'/sitemap.xml';

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(SiteContent $content, MadrasaSite $madrasa): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $site = $content->all();
        $paths = ['/'];

        if ($tenant = PublicTenant::find()) {
            $schoolPaths = PublicTenant::run($tenant, fn (): array => $madrasa->sitemapPaths($tenant));

            if (PublicTenant::isHomepage()) {
                // "/" and "/madrasa" are one page, and the software page moved.
                $schoolPaths = array_diff($schoolPaths, ['/madrasa']);
                $paths[] = '/software';
            }

            $paths = [...$paths, ...array_values($schoolPaths)];
        }
        // Other madrasas: their front page, from which the rest is linked.
        foreach (Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->where('website_enabled', true)->orderBy('id')->limit(5000)->get() as $madrasaSite) {
            if (! PublicTenant::isConfigured($madrasaSite)) {
                $paths[] = PublicTenant::canonicalPath($madrasaSite);
            }
        }
        foreach (['privacy', 'terms'] as $document) {
            if (array_filter($site[$document]) !== []) {
                $paths[] = '/'.$document;
            }
        }

        $urls = implode('', array_map(
            fn (string $path): string => '<url><loc>'.e($base.$path).'</loc></url>',
            $paths,
        ));

        return response(
            '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>',
            200,
            ['Content-Type' => 'application/xml; charset=UTF-8'],
        );
    }
}
