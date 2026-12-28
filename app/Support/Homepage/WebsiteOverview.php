<?php

namespace App\Support\Homepage;

use App\Models\ContactInquiry;
use App\Models\HomepageEntry;
use App\Models\Tenant;
use App\Services\HomepageContent;
use App\Services\MadrasaSite;
use Illuminate\Database\Eloquent\Builder;

/**
 * How far the website is, for the people who fill it: what visitors see now, what
 * is hidden and why, and what is still missing. Call inside the madrasa's context.
 */
class WebsiteOverview
{
    /** The content that fills a section of the home page. The other sections have settings instead. */
    private const FILLED_BY = [
        'hero' => 'slide', 'services' => 'service', 'stats' => 'stat', 'departments' => 'department', 'news' => 'news',
        'questions' => 'question', 'articles' => 'article', 'library' => 'book', 'gallery' => 'gallery', 'achievers' => 'holder',
    ];

    public function __construct(
        private readonly HomepageContent $content,
        private readonly MadrasaSite $site,
    ) {}

    /**
     * How many of each kind there are, and how many of them visitors can read now.
     *
     * @return array<string, array{total: int, live: int}>
     */
    public function counts(): array
    {
        $perType = fn (Builder $query): array => $query->toBase()->selectRaw('type, COUNT(*) AS entries')->groupBy('type')->pluck('entries', 'type')->all();
        $total = $perType(HomepageEntry::query());
        $live = $perType($this->content->onlyPublic(HomepageEntry::query()));
        $counts = [];

        foreach (array_keys(EntryTypes::all()) as $type) {
            $counts[$type] = EntryTypes::model($type) === HomepageEntry::class
                ? ['total' => (int) ($total[$type] ?? 0), 'live' => (int) ($live[$type] ?? 0)]
                : ['total' => $this->content->query($type, publicOnly: false)->count(), 'live' => $this->content->query($type)->count()];
        }

        return $counts;
    }

    /**
     * The sections of the home page in their order, and whether visitors see them.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, array{total: int, live: int}>  $counts
     * @return list<array{key: string, state: 'shown'|'off'|'empty', type: string|null, live: int|null}>
     */
    public function sections(Tenant $tenant, array $settings, array $counts): array
    {
        $shown = array_column($this->site->home($tenant, $this->site->counts($tenant)), 'key');

        return array_map(function (array $section) use ($shown, $counts): array {
            $key = $section['key'];
            $type = self::FILLED_BY[$key] ?? null;
            // The page itself leaves this one out while nobody is in it.
            $empty = ! in_array($key, $shown, true) || ($key === 'achievers' && $counts['holder']['live'] === 0);

            return [
                'key' => $key,
                'state' => ! $section['enabled'] ? 'off' : ($empty ? 'empty' : 'shown'),
                'type' => $type,
                'live' => $type === null ? null : $counts[$type]['live'],
            ];
        }, array_values($settings['sections']));
    }

    /**
     * What a madrasa's website needs before it looks finished, most important first.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, array{total: int, live: int}>  $counts
     * @return list<array{key: string, done: bool}>
     */
    public function steps(Tenant $tenant, array $settings, array $counts): array
    {
        $written = fn (mixed $words): bool => $this->content->pick($words) !== '';
        $contact = $settings['contact'];
        $steps = [
            'logo' => $tenant->logo_path !== null || PublicTenant::isConfigured($tenant),
            'identity' => $written($settings['identity']['name']),
            'contact' => $written($contact['address']) && (filled($contact['phone']) || filled($contact['whatsapp'])),
            'slide' => $counts['slide']['live'] > 0,
            'about' => $written($settings['about']['intro']),
            'service' => $counts['service']['live'] > 0,
            'department' => $counts['department']['live'] > 0,
            'pages' => $written($settings['pages']['admissions']),
            'news' => $counts['news']['live'] > 0,
            'gallery' => $counts['gallery']['live'] > 0,
        ];

        return array_map(fn (string $key, bool $done): array => ['key' => $key, 'done' => $done], array_keys($steps), array_values($steps));
    }

    /** Messages of visitors that nobody has looked at. */
    public function newMessages(): int
    {
        return ContactInquiry::query()->where('status', 'new')->count();
    }
}
