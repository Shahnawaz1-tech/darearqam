<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HomepageEntryRequest;
use App\Models\GalleryImage;
use App\Models\HomepageEntry;
use App\Models\Notice;
use App\Models\Tenant;
use App\Services\HomepageContent;
use App\Services\HomepageSettings;
use App\Support\Homepage\EntryTypes;
use App\Support\Homepage\PublicImage;
use App\Support\Homepage\PublicTenant;
use App\Support\Homepage\StarterContent;
use App\Support\MadrasaAddress;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Owner and admin only; see routes/web.php. All queries are tenant-scoped. */
class HomepageController extends Controller
{
    public function __construct(
        private readonly HomepageContent $content,
        private readonly HomepageSettings $settings,
        private readonly TenantContext $tenants,
    ) {}

    public function index(Request $request): Response
    {
        $tab = $request->string('tab')->value();
        $type = array_key_exists($tab, EntryTypes::all()) ? $tab : null;
        $entries = null;

        if ($type !== null) {
            $query = $this->content->query($type, publicOnly: false);
            $term = $request->string('q')->trim()->value();
            if ($term !== '') {
                $this->content->search($query, $type, $term);
            }
            $entries = $query->paginate(15)->withQueryString()
                ->through(fn (Model $record): array => $this->content->raw($type, $record));
        }

        return Inertia::render('admin/homepage', [
            'tab' => $type ?? 'settings',
            'q' => $request->string('q')->value(),
            'types' => EntryTypes::all(),
            'entries' => $entries,
            'settings' => $this->settings->get(),
            'website' => $this->website(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->settings->rules());
        $current = $this->settings->get();
        $next = $current;

        // Replace validated keys only, so uploaded image paths survive.
        foreach ($this->settings->defaults() as $group => $default) {
            if (! array_key_exists($group, $validated)) {
                continue;
            }
            $next[$group] = array_is_list($default)
                ? array_values($validated[$group])
                : array_replace($current[$group], $validated[$group]);
        }

        $this->settings->save($next, $request->user());

        return back()->with('success', __('Website settings saved.'));
    }

    /** Opens or closes the website, and sets its address. */
    public function publish(Request $request): HttpResponse
    {
        $tenant = $this->tenants->current() ?? abort(403);
        $request->merge(['slug' => MadrasaAddress::clean($request->input('slug'))]);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'slug' => ['required', ...MadrasaAddress::rules($tenant)],
        ], MadrasaAddress::messages());

        $tenant->forceFill(['website_enabled' => $data['enabled'], 'slug' => $data['slug']])->save();

        // The address this page was opened at has just stopped working.
        if (MadrasaHost::current() !== null && MadrasaHost::find($request->getHost())?->is($tenant) !== true) {
            return Inertia::location(MadrasaHost::url($tenant, 'admin/homepage') ?? MadrasaHost::mainUrl('admin/homepage'));
        }

        return back()->with('success', $data['enabled'] ? __('Your website is open to visitors.') : __('Your website is closed to visitors.'));
    }

    /** @return array{enabled: bool, always_open: bool, slug: string|null, url: string|null, base: string, ending: string} */
    private function website(): array
    {
        $tenant = $this->tenants->current() ?? abort(403);
        $domain = MadrasaHost::domain();

        return [
            'enabled' => $tenant->website_enabled,
            // The server settings already name this madrasa as the public one.
            'always_open' => PublicTenant::isConfigured($tenant),
            'slug' => $tenant->slug,
            'url' => PublicTenant::link($tenant),
            // What stands before and after the name in the address.
            'base' => $domain === null ? url('m').'/' : '',
            'ending' => $domain === null ? '' : ".{$domain}",
        ];
    }

    public function updateImage(Request $request, string $slot): RedirectResponse
    {
        $path = HomepageSettings::IMAGES[$slot] ?? abort(404);
        $request->validate([
            'image' => PublicImage::rules(),
            'remove' => ['boolean'],
        ]);

        $settings = $this->settings->get();
        $old = Arr::get($settings, $path);
        $file = $request->file('image');

        if ($file === null && ! $request->boolean('remove')) {
            return back()->withErrors(['image' => __('Choose an image first.')]);
        }

        Arr::set($settings, $path, $file ? PublicImage::store($file, $this->tenantId()) : null);
        $this->settings->save($settings, $request->user());
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return back()->with('success', __('Image updated.'));
    }

    public function store(HomepageEntryRequest $request, string $type): RedirectResponse
    {
        $model = EntryTypes::model($type);
        $record = new $model;

        if ($record instanceof HomepageEntry) {
            $record->type = $type;
        }
        if ($record instanceof Notice) {
            $record->created_by = $request->user()->id;
        }

        $this->write($request, $type, $record);

        return back()->with('success', 'Added.');
    }

    public function update(HomepageEntryRequest $request, string $type, int $id): RedirectResponse
    {
        $this->write($request, $type, $this->find($type, $id));

        return back()->with('success', 'Saved.');
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $record = $this->find($type, $id);
        $files = [
            'public' => $record->getAttribute($record instanceof GalleryImage ? 'path' : 'image_path'),
            'local' => $record->getAttribute('file_path'),
        ];
        $record->delete();

        foreach (array_filter($files) as $disk => $path) {
            Storage::disk($disk)->delete($path);
        }

        return back()->with('success', 'Deleted.');
    }

    public function starter(Request $request, StarterContent $starter): RedirectResponse
    {
        $starter->apply($request->user(), Tenant::query()->findOrFail($this->tenantId()));

        return back()->with('success', __('Starter content added. Review it before publishing the website.'));
    }

    private function find(string $type, int $id): Model
    {
        abort_unless(array_key_exists($type, EntryTypes::all()), 404);

        // The tenant scope makes another madrasa's id a 404.
        return $this->content->query($type, publicOnly: false)->findOrFail($id);
    }

    private function tenantId(): int
    {
        return (int) $this->tenants->current()?->getKey();
    }

    private function write(HomepageEntryRequest $request, string $type, Model $record): void
    {
        $data = $request->validated();
        $title = $data['title'];
        $primary = (string) ($this->content->pick($title));
        $imageColumn = $record instanceof GalleryImage ? 'path' : 'image_path';
        $obsolete = [];

        if (isset($data['image'])) {
            $obsolete['public'] = $record->getAttribute($imageColumn);
            $record->setAttribute($imageColumn, PublicImage::store($data['image'], $this->tenantId()));
        }

        if ($record instanceof Notice) {
            $body = $data['body'] ?? [];
            $record->fill([
                'title' => mb_substr($primary, 0, 200),
                'body' => $this->content->pick($body),
                'type' => $data['category'],
                'translations' => ['title' => $title, 'summary' => $data['summary'] ?? [], 'body' => $body],
                'published_at' => $data['published_at'] ?? ($record->published_at ?? now()),
                'is_published' => (bool) ($data['is_published'] ?? false),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
            ]);
        } elseif ($record instanceof GalleryImage) {
            $record->fill([
                'label' => mb_substr($primary, 0, 255),
                'translations' => ['title' => $title],
                'category' => $data['category'],
                'sort' => (int) ($data['sort'] ?? 0),
                'is_published' => (bool) ($data['is_published'] ?? false),
            ]);
        } else {
            /** @var HomepageEntry $record */
            $columns = ['title', 'summary', 'body', 'category', 'url', 'sort', 'is_published', 'is_featured', 'published_at'];
            $meta = Arr::except($data, [...$columns, 'image', 'file']);

            if (isset($data['file'])) {
                $obsolete['local'] = $record->file_path;
                $path = $data['file']->store("tenants/{$this->tenantId()}/library", 'local');
                if (! is_string($path)) {
                    throw new RuntimeException('The file could not be stored.');
                }
                $record->file_path = $path;
            }

            $publishedAt = $data['published_at'] ?? null;
            $record->fill([
                ...Arr::only($data, $columns),
                'sort' => (int) ($data['sort'] ?? 0),
                'is_published' => (bool) ($data['is_published'] ?? false),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'published_at' => $publishedAt ?? ($record->published_at ?? now()),
                'meta' => $meta,
            ]);
        }

        $record->save();

        foreach (array_filter($obsolete) as $disk => $path) {
            Storage::disk($disk)->delete($path);
        }
    }
}
