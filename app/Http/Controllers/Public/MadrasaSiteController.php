<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\HomepageEntry;
use App\Models\Tenant;
use App\Services\HomepageContent;
use App\Services\MadrasaSite;
use App\Support\Homepage\EntryTypes;
use App\Support\Homepage\PublicTenant;
use App\Support\PublicSeo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Inner pages of the madrasa website. The homepage is WelcomeController. */
class MadrasaSiteController extends Controller
{
    public function __construct(
        private readonly HomepageContent $content,
        private readonly MadrasaSite $site,
    ) {}

    public function section(Request $request, string $section): Response
    {
        $type = EntryTypes::SECTIONS[$section] ?? abort(404);
        $term = mb_substr($request->string('q')->trim()->value(), 0, 80);
        $category = $request->string('category')->value();

        return $this->asPublic(function (Tenant $tenant) use ($section, $type, $term, $category): Response {
            $query = $this->content->query($type);
            $categoryColumn = $type === 'news' ? 'type' : 'category';
            $categories = $type === 'department'
                ? []
                : (clone $query)->reorder()->whereNotNull($categoryColumn)->distinct()->pluck($categoryColumn)->filter()->values()->all();

            if ($category !== '') {
                $query->where($categoryColumn, $category);
            }
            if ($term !== '') {
                $this->content->search($query, $type, $term);
            }

            $site = $this->site->chrome($tenant);

            return Inertia::render('madrasa/list', [
                'site' => $site,
                'section' => $section,
                'items' => $query->paginate($type === 'gallery' ? 24 : 12)->withQueryString()
                    ->through(fn (Model $record): array => $this->content->present($type, $record)),
                'categories' => $categories,
                'filters' => ['q' => $term, 'category' => $category],
                'seo' => PublicSeo::for(PublicTenant::canonicalPath($tenant, $section), __(ucfirst($section)).' · '.$site['name'], $site['intro'] ?: $site['name']),
            ]);
        });
    }

    public function show(string $section, string $entry): Response
    {
        $type = EntryTypes::SECTIONS[$section] ?? abort(404);
        abort_if($type === 'gallery', 404);

        return $this->asPublic(function (Tenant $tenant) use ($section, $type, $entry): Response {
            $record = $this->content->query($type)->findOrFail((int) $entry);
            $item = $this->content->present($type, $record, withBody: true);
            $site = $this->site->chrome($tenant);
            $seo = PublicSeo::for(PublicTenant::canonicalPath($tenant, "{$section}/{$item['slug']}"), $item['title'].' · '.$site['name'], $item['summary'] ?: $site['name']);
            if ($item['image']) {
                $seo['image'] = rtrim((string) config('app.url'), '/').$item['image'];
            }

            return Inertia::render('madrasa/show', [
                'site' => $site,
                'section' => $section,
                'item' => $item,
                'seo' => $seo,
            ]);
        });
    }

    public function page(string $page): Response
    {
        return $this->asPublic(function (Tenant $tenant) use ($page): Response {
            $site = $this->site->chrome($tenant);
            $data = $this->site->page($page, $tenant) ?? abort(404);

            return Inertia::render('madrasa/page', [
                'site' => $site,
                'page' => $page,
                ...$data,
                'seo' => PublicSeo::for(PublicTenant::canonicalPath($tenant, "page/{$page}"), __(ucfirst($page)).' · '.$site['name'], $site['intro'] ?: $site['name']),
            ]);
        });
    }

    public function search(Request $request): Response
    {
        $term = mb_substr($request->string('q')->trim()->value(), 0, 80);

        return $this->asPublic(function (Tenant $tenant) use ($term): Response {
            $results = [];
            if (mb_strlen($term) >= 2) {
                foreach (EntryTypes::SECTIONS as $section => $type) {
                    if ($type === 'gallery') {
                        continue;
                    }
                    $query = $this->content->query($type);
                    $this->content->search($query, $type, $term);
                    $found = $this->content->presentMany($type, $query->limit(8));
                    if ($found !== []) {
                        $results[$section] = $found;
                    }
                }
            }
            $site = $this->site->chrome($tenant);

            return Inertia::render('madrasa/search', ['site' => $site, 'q' => $term, 'results' => (object) $results]);
        });
    }

    /** PDFs live on private storage; each mode needs its own permission. */
    public function file(int $entry, string $mode): StreamedResponse
    {
        return $this->asPublic(function () use ($entry, $mode): StreamedResponse {
            /** @var HomepageEntry $book */
            $book = $this->content->query('book')->findOrFail($entry);
            $allowed = $book->meta[$mode === 'download' ? 'allow_download' : 'allow_read'] ?? false;
            abort_unless($allowed && $book->file_path && Storage::disk('local')->exists($book->file_path), 404);
            $name = "book-{$book->id}.pdf";
            $headers = ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff'];

            return $mode === 'download'
                ? Storage::disk('local')->download($book->file_path, $name, $headers)
                : Storage::disk('local')->response($book->file_path, $name, $headers);
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(Tenant): T  $callback
     * @return T
     */
    private function asPublic(\Closure $callback): mixed
    {
        $tenant = PublicTenant::find() ?? abort(404);

        return PublicTenant::run($tenant, fn () => $callback($tenant));
    }
}
