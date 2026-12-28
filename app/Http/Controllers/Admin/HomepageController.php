<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HomepageEntryRequest;
use App\Models\GalleryImage;
use App\Models\HomepageEntry;
use App\Models\Notice;
use App\Models\PositionHolder;
use App\Models\Tenant;
use App\Services\HomepageContent;
use App\Services\HomepageSettings;
use App\Support\Homepage\EntryTypes;
use App\Support\Homepage\PublicImage;
use App\Support\Homepage\PublicTenant;
use App\Support\Homepage\StarterContent;
use App\Support\Homepage\WebsiteOverview;
use App\Support\MadrasaAddress;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Owner and admin only; see routes/web.php. All queries are tenant-scoped. */
class HomepageController extends Controller
{
    /** The parts of the settings, each with a page of its own on the website screen. */
    private const PANELS = ['sections', 'identity', 'about', 'contact', 'pages', 'menu', 'prayer', 'more'];

    public function __construct(
        private readonly HomepageContent $content,
        private readonly HomepageSettings $settings,
        private readonly TenantContext $tenants,
        private readonly WebsiteOverview $overview,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $tenant = $this->tenants->current() ?? abort(403);
        $tab = $request->string('tab')->value();
        $type = array_key_exists($tab, EntryTypes::all()) ? $tab : null;
        // Links from before the settings had pages of their own.
        $tab = $tab === 'settings' ? 'identity' : $tab;
        $tab = $type ?? (in_array($tab, self::PANELS, true) ? $tab : 'overview');
        $entries = null;

        if ($type !== null) {
            $query = $this->content->query($type, publicOnly: false);
            $term = $request->string('q')->trim()->value();
            if ($term !== '') {
                $this->content->search($query, $type, $term);
            }
            $entries = $query->paginate(15)->withQueryString()
                ->through(fn (Model $record): array => [
                    ...$this->content->raw($type, $record),
                    'scheduled' => $this->content->isScheduled($record),
                ]);
            // The last entry of the last page has just been deleted.
            if ($entries->isEmpty() && $entries->currentPage() > 1) {
                return redirect()->to($entries->url($entries->lastPage()));
            }
        }

        $settings = $this->settings->get();
        $counts = $this->overview->counts();

        return Inertia::render('admin/homepage', [
            'tab' => $tab,
            'q' => $request->string('q')->value(),
            'types' => EntryTypes::all(),
            'sortable' => EntryTypes::SORTABLE,
            'counts' => $counts,
            'entries' => $entries,
            'settings' => $settings,
            'website' => $this->website(),
            'sections' => in_array($tab, ['overview', 'sections'], true) ? $this->overview->sections($tenant, $settings, $counts) : null,
            'steps' => $tab === 'overview' ? $this->overview->steps($tenant, $settings, $counts) : null,
            'newMessages' => $tab === 'overview' ? $this->overview->newMessages() : null,
            // Offered to be copied, never published by itself.
            'office' => $tab === 'contact' ? [
                'phone' => (string) $tenant->contact_phone,
                'whatsapp' => (string) $tenant->whatsapp,
                'email' => (string) $tenant->contact_email,
                'address' => (string) $tenant->address,
            ] : null,
            'standardMenu' => $tab === 'menu' ? $this->settings->defaultNav() : null,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        // Each part of the screen sends its own groups, so that saving one part
        // cannot put back an old value of another.
        $groups = array_values(array_intersect(array_keys($this->settings->defaults()), array_keys($request->all())));
        $validated = $request->validate($this->settings->rulesFor($groups), $this->settings->messages(), $this->settings->attributes());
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

    /** @return array{enabled: bool, always_open: bool, slug: string|null, url: string|null, preview: string|null, base: string, ending: string} */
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
            // "/" of a madrasa's own address takes signed-in people to their dashboard.
            'preview' => MadrasaHost::url($tenant, 'madrasa') ?? PublicTenant::link($tenant),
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
        // A new one stands last. The arrows of the list change the order.
        if (in_array($type, EntryTypes::SORTABLE, true)) {
            $record->setAttribute('sort', (int) $this->content->query($type, publicOnly: false)->max('sort') + 1);
        }
        if ($record instanceof Notice) {
            $record->created_by = $request->user()->id;
        }

        $this->write($request, $type, $record);

        return back()->with('success', __('Added.'));
    }

    public function update(HomepageEntryRequest $request, string $type, int $id): RedirectResponse
    {
        $this->write($request, $type, $this->find($type, $id));

        return back()->with('success', __('Saved.'));
    }

    /** Shows one entry to visitors, or takes it off the website, without opening its form. */
    public function publishEntry(Request $request, string $type, int $id): RedirectResponse
    {
        $publish = $request->boolean('is_published');
        $record = $this->find($type, $id);

        if ($publish && $missing = EntryTypes::missingToPublish($type, $this->content->raw($type, $record))) {
            return back()->withErrors(['message' => reset($missing)]);
        }

        $record->setAttribute('is_published', $publish);
        $record->save();

        return back()->with('success', match (true) {
            ! $publish => __('Visitors no longer see it.'),
            $this->content->isScheduled($record) => __('Published. Visitors see it from its date on.'),
            default => __('Visitors can see it now.'),
        });
    }

    /** Moves an entry one place up or down in the order visitors see. */
    public function move(Request $request, string $type, int $id): RedirectResponse
    {
        abort_unless(in_array($type, EntryTypes::SORTABLE, true), 404);
        $step = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'] === 'up' ? -1 : 1;

        DB::transaction(function () use ($type, $id, $step): void {
            $records = $this->content->query($type, publicOnly: false)->lockForUpdate()->get()->all();
            $from = array_search($id, array_map(fn (Model $record): int => (int) $record->getKey(), $records), true);
            abort_if($from === false, 404);

            if (! isset($records[$from + $step])) {
                return;
            }
            [$records[$from], $records[$from + $step]] = [$records[$from + $step], $records[$from]];

            // Older entries can share a number, so everyone gets the number of their place.
            foreach ($records as $place => $record) {
                $record->setAttribute('sort', $place);
                $record->save();
            }
        });

        return back();
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $record = $this->find($type, $id);
        $files = [
            'public' => $record->getAttribute($this->imageColumn($record)),
            'local' => $record->getAttribute('file_path'),
        ];
        $record->delete();

        foreach (array_filter($files) as $disk => $path) {
            Storage::disk($disk)->delete($path);
        }

        return back()->with('success', __('Deleted.'));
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

    private function imageColumn(Model $record): string
    {
        return match (true) {
            $record instanceof GalleryImage => 'path',
            $record instanceof PositionHolder => 'photo_path',
            default => 'image_path',
        };
    }

    private function tenantId(): int
    {
        return (int) $this->tenants->current()?->getKey();
    }

    private function write(HomepageEntryRequest $request, string $type, Model $record): void
    {
        $data = $request->validated();
        // A position holder has one name, not a title in every language.
        $title = $data['title'] ?? [];
        $primary = $this->content->pick($title);
        $imageColumn = $this->imageColumn($record);
        $obsolete = [];

        if (isset($data['image'])) {
            $obsolete['public'] = $record->getAttribute($imageColumn);
            $record->setAttribute($imageColumn, PublicImage::store($data['image'], $this->tenantId()));
        } elseif ($data['remove_image'] ?? false) {
            $obsolete['public'] = $record->getAttribute($imageColumn);
            $record->setAttribute($imageColumn, null);
        }

        if ($record instanceof Notice) {
            $body = $data['body'] ?? [];
            $record->fill([
                'title' => mb_substr($primary, 0, 200),
                'body' => $this->content->pick($body),
                'type' => $data['category'],
                'translations' => ['title' => $title, 'summary' => $data['summary'] ?? [], 'body' => $body],
                'published_at' => $data['published_at'] ?? ($record->published_at ?? $this->content->today()),
                'is_published' => (bool) ($data['is_published'] ?? false),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
            ]);
        } elseif ($record instanceof GalleryImage) {
            $record->fill([
                'label' => mb_substr($primary, 0, 255),
                'translations' => ['title' => $title],
                'category' => $data['category'],
                'is_published' => (bool) ($data['is_published'] ?? false),
            ]);
        } elseif ($record instanceof PositionHolder) {
            $record->fill([
                ...Arr::only($data, ['name', 'father', 'course', 'exam', 'rank', 'marks', 'total', 'quote']),
                'is_published' => (bool) ($data['is_published'] ?? false),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
            ]);
        } else {
            /** @var HomepageEntry $record */
            $columns = ['title', 'summary', 'body', 'category', 'url', 'is_published', 'is_featured', 'published_at'];
            $meta = Arr::except($data, [...$columns, 'image', 'remove_image', 'file', 'remove_file']);

            if (isset($data['file'])) {
                $obsolete['local'] = $record->file_path;
                $path = $data['file']->store("tenants/{$this->tenantId()}/library", 'local');
                if (! is_string($path)) {
                    throw new RuntimeException('The file could not be stored.');
                }
                $record->file_path = $path;
            } elseif ($data['remove_file'] ?? false) {
                $obsolete['local'] = $record->file_path;
                $record->file_path = null;
            }

            $publishedAt = isset($data['published_at'])
                ? Carbon::parse($data['published_at'], $this->content->timezone())->utc()
                : null;
            $record->fill([
                ...Arr::only($data, $columns),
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
