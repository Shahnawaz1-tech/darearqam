<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\MadrasaSite;
use App\Services\SiteContent;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaHost;
use Illuminate\Http\Response;

class CrawlerController extends Controller
{
    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        foreach (['admin', 'platform', 'dashboard', 'settings', 'student', 'teacher', 'parent', 'staff', 'operator', 'offline', 'attendance', 'invitations', 'reset-password', 'email', 'verify'] as $path) {
            $lines[] = "Disallow: /{$path}";
        }
        $lines[] = 'Sitemap: '.$this->base().'/sitemap.xml';

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(SiteContent $content, MadrasaSite $madrasa): Response
    {
        $onOwnAddress = MadrasaHost::current() !== null;
        $paths = $onOwnAddress ? [] : ['/'];

        // Pages that are known under another address are listed there, not here.
        if (($tenant = PublicTenant::find()) && ($onOwnAddress || MadrasaHost::of($tenant) === null)) {
            $schoolPaths = PublicTenant::run($tenant, fn (): array => $madrasa->sitemapPaths($tenant));

            if ($onOwnAddress) {
                $paths[] = '/';
                $schoolPaths = array_diff($schoolPaths, ['/madrasa']);
            } elseif (PublicTenant::isHomepage()) {
                // "/" and "/madrasa" are one page, and the software page moved.
                $schoolPaths = array_diff($schoolPaths, ['/madrasa']);
                $paths[] = '/software';
            }

            $paths = [...$paths, ...array_values($schoolPaths)];
        }

        return $this->xml($onOwnAddress ? $paths : [...$paths, ...$this->otherPaths($content)]);
    }

    /** @return list<string> what the main address has besides the configured madrasa's website */
    private function otherPaths(SiteContent $content): array
    {
        $site = $content->all();
        $paths = [];

        // Other madrasas: their front page, from which the rest is linked.
        foreach (Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->where('website_enabled', true)->orderBy('id')->limit(5000)->get() as $madrasaSite) {
            if (! PublicTenant::isConfigured($madrasaSite) && MadrasaHost::domain() === null) {
                $paths[] = PublicTenant::canonicalPath($madrasaSite);
            }
        }
        foreach (['privacy', 'terms'] as $document) {
            if (array_filter($site[$document]) !== []) {
                $paths[] = '/'.$document;
            }
        }

        return $paths;
    }

    /** @param  list<string>  $paths */
    private function xml(array $paths): Response
    {
        $base = $this->base();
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

    private function base(): string
    {
        $madrasa = MadrasaHost::current();

        return rtrim(($madrasa === null ? null : MadrasaHost::url($madrasa)) ?? (string) config('app.url'), '/');
    }
}
