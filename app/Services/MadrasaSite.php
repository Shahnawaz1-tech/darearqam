<?php

namespace App\Services;

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Support\Homepage\EntryTypes;
use App\Support\Homepage\PublicImage;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\PlatformDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Assembles what visitors see, in their language. Call inside the public
 * tenant's context.
 */
class MadrasaSite
{
    public function __construct(
        private readonly HomepageContent $content,
        private readonly HomepageSettings $settings,
        private readonly PrayerTimes $prayerTimes,
    ) {}

    /**
     * Header, footer and identity, shared by every public page.
     *
     * @return array<string, mixed>
     */
    public function chrome(?Tenant $tenant): array
    {
        $s = $tenant ? $this->settings->get() : $this->settings->defaults();
        $p = fn (mixed $value): string => $this->content->pick($value);
        $nav = array_map(fn (array $item): array => [
            'label' => $p($item['label'] ?? []),
            'url' => $item['url'],
            'children' => array_map(fn (array $child): array => ['label' => $p($child['label'] ?? []), 'url' => $child['url']], $item['children'] ?? []),
        ], $s['nav']);
        $legal = array_values(array_filter(['privacy', 'terms'], fn (string $page): bool => $p($s['pages'][$page]) !== ''));

        return [
            'configured' => $tenant !== null,
            'base' => PublicTenant::base(),
            'apply' => $tenant !== null && app(OnlineAdmissions::class)->isOpen($tenant),
            // Its owner is looking before visitors can.
            'preview' => $tenant !== null && ! PublicTenant::isOpen($tenant),
            'name' => $p($s['identity']['name']) ?: ($tenant->name ?? (string) config('app.name')),
            'names' => $s['identity']['name'],
            'tagline' => $p($s['identity']['tagline']),
            'intro' => $p($s['identity']['intro']),
            // What search engines and shared links say of the home page.
            'metaTitle' => $p($s['seo']['title']),
            'metaDescription' => $p($s['seo']['description']),
            'logo' => $tenant?->logoUrl() ?? '/images/madrasa.svg',
            'announcement' => $s['announcement']['enabled'] && $p($s['announcement']['text']) !== ''
                ? ['text' => $p($s['announcement']['text']), 'url' => $s['announcement']['url']]
                : null,
            'social' => array_filter($s['social']),
            'contact' => [
                'address' => $p($s['contact']['address']),
                'hours' => $p($s['contact']['hours']),
                // A box left empty is stored as null; the pages expect text.
                'phone' => (string) $s['contact']['phone'],
                'whatsapp' => (string) $s['contact']['whatsapp'],
                'email' => (string) $s['contact']['email'],
                'map' => (string) $s['contact']['map_embed_url'],
            ],
            'nav' => $nav,
            'footerText' => $p($s['footer']['text']),
            'footerDepartments' => $tenant
                ? array_slice($this->content->presentMany('department', $this->content->query('department')), 0, 6)
                : [],
            'legal' => $legal,
            'hijriOffset' => (int) $s['prayer']['hijri_offset'],
            'timezone' => $s['prayer']['timezone'],
        ];
    }

    /**
     * The figures a statistic can show instead of a typed number.
     *
     * @return array{students: int, teachers: int, classes: int}
     */
    public function counts(Tenant $madrasa): array
    {
        return [
            'students' => Student::withoutGlobalScopes()
                ->where('tenant_id', $madrasa->id)->whereNull('deleted_at')->where('status', 'active')->count(),
            'teachers' => PlatformDatabase::table('tenant_user')
                ->where('tenant_id', $madrasa->id)->where('role', 'staff')->count(),
            'classes' => MadrasaClass::withoutGlobalScopes()
                ->where('tenant_id', $madrasa->id)->where('is_active', true)->count(),
        ];
    }

    /**
     * Homepage sections that are enabled and have something to show. A heading of
     * the madrasa's own replaces the usual one.
     *
     * @param  array<string, int>  $counts
     * @return list<array{key: string, title: string, text: string, data: object}>
     */
    public function home(Tenant $tenant, array $counts): array
    {
        $s = $this->settings->get();
        $list = fn (string $type, int $limit): array => $this->content->presentMany($type, $this->content->query($type)->limit($limit));
        $data = [];

        foreach ($s['sections'] as $section) {
            if (! $section['enabled']) {
                continue;
            }

            $key = $section['key'];
            $value = match ($key) {
                'hero' => ['slides' => $list('slide', 8)],
                'services' => ['items' => $list('service', 12)],
                'about' => $this->about($s),
                'stats' => ['items' => $this->stats($tenant, $s, $counts)],
                'departments' => ['items' => $this->departments()],
                'news' => ['items' => $list('news', 6)],
                'questions' => ['latest' => $list('question', 5), 'featured' => $this->content->presentMany('question', $this->content->query('question')->where('is_featured', true)->limit(5))],
                'articles' => ['items' => $list('article', 9)],
                'library' => ['items' => $list('book', 8)],
                'prayer' => $this->prayer($s),
                'gallery' => ['items' => $list('gallery', 12)],
                'app' => $this->appPromo($s),
                default => [],
            };

            // The hero, results and contact blocks always render; the rest only with content.
            if (! in_array($key, ['hero', 'results', 'contact', 'achievers'], true)
                && ($value === null || ($value['items'] ?? null) === [] || ($key === 'questions' && $value['latest'] === []))) {
                continue;
            }

            $data[] = [
                'key' => $key,
                'title' => $this->content->pick($section['title'] ?? null),
                'text' => $this->content->pick($section['text'] ?? null),
                'data' => (object) ($value ?? []),
            ];
        }

        return $data;
    }

    /** @return array{about: array<string, mixed>|null, body: string}|null */
    public function page(string $page, Tenant $tenant): ?array
    {
        $s = $this->settings->get();

        if ($page === 'about') {
            return ['about' => $this->about($s, full: true), 'body' => ''];
        }
        if ($page === 'contact') {
            return ['about' => null, 'body' => ''];
        }
        if (! in_array($page, HomepageSettings::PAGES, true)) {
            return null;
        }

        $body = $this->content->pick($s['pages'][$page]);

        // Legal pages exist only once approved text has been entered.
        if ($body === '' && in_array($page, ['privacy', 'terms'], true)) {
            return null;
        }

        return ['about' => null, 'body' => $body];
    }

    /** @return list<string> */
    public function sitemapPaths(Tenant $tenant): array
    {
        $paths = ['/madrasa', '/madrasa/page/about', '/madrasa/page/contact'];
        $s = $this->settings->get();

        foreach (HomepageSettings::PAGES as $page) {
            if (array_filter($s['pages'][$page]) !== []) {
                $paths[] = "/madrasa/page/{$page}";
            }
        }

        foreach (EntryTypes::SECTIONS as $section => $type) {
            $items = $this->content->presentMany($type, $this->content->query($type)->limit(1000));
            if ($items === []) {
                continue;
            }
            $paths[] = "/madrasa/{$section}";
            if ($type !== 'gallery') {
                foreach ($items as $item) {
                    $paths[] = "/madrasa/{$section}/".rawurlencode($item['slug']);
                }
            }
        }

        return $paths;
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>|null
     */
    private function about(array $s, bool $full = false): ?array
    {
        $about = [
            'intro' => $this->content->pick($s['about']['intro']),
            'mission' => $this->content->pick($s['about']['mission']),
            'vision' => $this->content->pick($s['about']['vision']),
            'founder' => $this->content->pick($s['about']['founder']),
            'history' => $this->content->pick($s['about']['history']),
        ];

        if (implode('', $about) === '') {
            return null;
        }

        return $about + [
            'established' => $s['about']['established'] ? substr($s['about']['established'], 0, 4) : '',
            'image' => PublicImage::url($s['about']['image_path']),
            'founderImage' => $full ? PublicImage::url($s['about']['founder_image_path']) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function departments(): array
    {
        $featured = $this->content->query('department')->where('is_featured', true)->limit(8);
        $items = $this->content->presentMany('department', $featured);

        // With nothing marked featured, show the first departments in order.
        return $items ?: $this->content->presentMany('department', $this->content->query('department')->limit(8));
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  array<string, int>  $counts
     * @return list<array{id: mixed, label: string, value: int}>
     */
    private function stats(Tenant $tenant, array $s, array $counts): array
    {
        $established = $s['about']['established'];
        $items = [];

        foreach ($this->content->query('stat')->get() as $stat) {
            $source = $stat->getAttribute('meta')['source'] ?? 'manual';
            $value = match ($source) {
                'students' => $counts['students'],
                'teachers' => $counts['teachers'],
                'classes' => $counts['classes'],
                'departments' => $this->content->query('department')->count(),
                'branches' => DB::table('branches')->where('tenant_id', $tenant->getKey())->where('is_active', true)->count(),
                'years' => $established ? (int) now()->diffInYears($established, true) : 0,
                default => (int) ($stat->getAttribute('meta')['value'] ?? 0),
            };

            if ($value > 0) {
                $items[] = ['id' => $stat->getKey(), 'label' => $this->content->pick($stat->getAttribute('title')), 'value' => $value];
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>|null
     */
    private function prayer(array $s): ?array
    {
        $prayer = $s['prayer'];

        if ($prayer['latitude'] === null || $prayer['longitude'] === null) {
            return null;
        }

        $today = now($prayer['timezone']);

        return [
            'city' => $this->content->pick($prayer['city']),
            'date' => $today->toDateString(),
            'timezone' => $prayer['timezone'],
            'method' => $prayer['method'],
            'times' => $this->prayerTimes->for($today->toDateTimeImmutable(), (float) $prayer['latitude'], (float) $prayer['longitude'], $prayer['timezone'], $prayer['method'], $prayer['asr']),
        ];
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>|null
     */
    private function appPromo(array $s): ?array
    {
        // A box left empty is stored as null.
        if (blank($s['app']['play_url']) && blank($s['app']['store_url'])) {
            return null;
        }

        return [
            'description' => $this->content->pick($s['app']['description']),
            'play' => $s['app']['play_url'],
            'store' => $s['app']['store_url'],
            'image' => PublicImage::url($s['app']['image_path']),
        ];
    }
}
