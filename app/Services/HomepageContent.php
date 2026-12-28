<?php

namespace App\Services;

use App\Models\GalleryImage;
use App\Models\HomepageEntry;
use App\Models\Notice;
use App\Models\PositionHolder;
use App\Models\Tenant;
use App\Support\Homepage\EntryTypes;
use App\Support\Homepage\PublicImage;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Reads website content from its tables into one shape. Every method
 * expects the tenant context to be set already.
 */
class HomepageContent
{
    public const LOCALES = ['ur', 'en', 'ar'];

    public function __construct(private readonly TenantContext $tenants) {}

    /** The clock on the madrasa's wall. Times are typed in it and stored in UTC. */
    public function timezone(): string
    {
        return $this->tenants->current()?->timezone ?: Tenant::TIMEZONE;
    }

    /** @return Builder<Model> */
    public function query(string $type, bool $publicOnly = true): Builder
    {
        $model = EntryTypes::model($type);
        /** @var Builder<Model> $query */
        $query = $model::query();

        if ($model === HomepageEntry::class) {
            $query->where('type', $type);
        }

        // Notices addressed to students or one class are never public, so the website
        // screen does not list them either. They are kept on the Notices screen.
        if ($model === Notice::class) {
            $query->where('audience', 'all');
        }

        if ($publicOnly) {
            $this->onlyPublic($query);
        }

        if ($model === Notice::class) {
            return $query->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id');
        }

        if ($model === PositionHolder::class) {
            return $query->orderByDesc('is_featured')->orderBy('rank')->orderByDesc('id');
        }

        if (in_array($type, ['question', 'article'], true)) {
            return $query->orderByDesc('published_at')->orderByDesc('id');
        }

        return $query->orderBy('sort')->orderBy('id');
    }

    /**
     * Leaves out drafts and what is published on a later day.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function onlyPublic(Builder $query): Builder
    {
        $query->where('is_published', true);

        // A notice has a day and no hour: it appears when that day begins at the madrasa.
        return match ($query->getModel()::class) {
            Notice::class => $query->where(fn (Builder $q) => $q->whereNull('published_at')->orWhereDate('published_at', '<=', $this->today())),
            HomepageEntry::class => $query->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now())),
            default => $query,
        };
    }

    /**
     * Matches the title and text in every language.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function search(Builder $query, string $type, string $term): Builder
    {
        $columns = match (EntryTypes::model($type)) {
            Notice::class => ['title', 'body', 'translations'],
            GalleryImage::class => ['label', 'translations'],
            PositionHolder::class => ['name', 'father', 'course'],
            default => ['title', 'summary', 'body', 'category'],
        };
        // "!" escapes wildcards the same way on MySQL and SQLite. LOWER() because
        // MySQL compares JSON columns case-sensitively.
        $like = fn (string $value): string => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($value)).'%';
        // SQLite keeps non-Latin JSON text as \uXXXX escapes.
        $patterns = [$like($term), $like(trim((string) json_encode($term), '"'))];

        return $query->where(function (Builder $q) use ($columns, $patterns): void {
            foreach ($columns as $column) {
                foreach ($patterns as $pattern) {
                    $q->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$pattern]);
                }
            }
        });
    }

    /**
     * The full editable record, all languages.
     *
     * @return array<string, mixed>
     */
    public function raw(string $type, Model $record): array
    {
        $blank = array_fill_keys(self::LOCALES, '');

        if ($record instanceof Notice) {
            $translations = $record->translations ?? [];

            return [
                'id' => $record->id,
                'title' => ($translations['title'] ?? []) ?: ['en' => $record->title] + $blank,
                'summary' => $translations['summary'] ?? $blank,
                'body' => ($translations['body'] ?? []) ?: ['en' => (string) $record->body] + $blank,
                'category' => $record->type,
                'image_url' => PublicImage::url($record->image_path),
                'published_at' => $record->published_at?->toDateString(),
                'is_published' => $record->is_published,
                'is_featured' => $record->is_featured,
            ];
        }

        if ($record instanceof GalleryImage) {
            return [
                'id' => $record->id,
                'title' => $record->translations['title'] ?? ['ur' => $record->label] + $blank,
                'category' => $record->category,
                'image_url' => PublicImage::url($record->path),
                'sort' => $record->sort,
                'is_published' => $record->is_published,
            ];
        }

        if ($record instanceof PositionHolder) {
            return [
                'id' => $record->id,
                'title' => ['ur' => $record->name] + $blank,
                ...$record->only(['name', 'father', 'course', 'exam', 'rank', 'marks', 'total', 'quote']),
                'image_url' => PublicImage::url($record->photo_path),
                'is_published' => $record->is_published,
                'is_featured' => $record->is_featured,
            ];
        }

        /** @var HomepageEntry $record */
        return [
            'id' => $record->id,
            'title' => $record->title,
            'summary' => $record->summary ?? $blank,
            'body' => $record->body ?? $blank,
            'category' => $record->category,
            'image_url' => PublicImage::url($record->image_path),
            'has_file' => $record->file_path !== null,
            'url' => $record->url,
            'sort' => $record->sort,
            'is_published' => $record->is_published,
            'is_featured' => $record->is_featured,
            'published_at' => $record->published_at?->copy()->setTimezone($this->timezone())->format('Y-m-d\TH:i'),
        ] + ($record->meta ?? []);
    }

    /** Published, but its day has not come yet. */
    public function isScheduled(Model $record): bool
    {
        return match (true) {
            $record instanceof Notice => $record->published_at !== null && $record->published_at->toDateString() > $this->today(),
            $record instanceof HomepageEntry => $record->published_at?->isFuture() ?? false,
            default => false,
        };
    }

    /** The date at the madrasa. */
    public function today(): string
    {
        return now($this->timezone())->toDateString();
    }

    /**
     * One record in the visitor's language, safe to send to the browser.
     *
     * @return array<string, mixed>
     */
    public function present(string $type, Model $record, bool $withBody = false): array
    {
        $raw = $this->raw($type, $record);
        $title = $this->pick($raw['title']);
        $date = match (true) {
            $record instanceof GalleryImage => null,
            // The day at the madrasa, which can be a day ahead of UTC.
            $record instanceof HomepageEntry => ($record->published_at ?? $record->created_at)?->copy()->setTimezone($this->timezone()),
            default => $record->getAttribute('published_at') ?? $record->getAttribute('created_at'),
        };

        $item = [
            'id' => $raw['id'],
            'slug' => $this->slug($raw['id'], $title),
            'title' => $title,
            'titles' => $raw['title'],
            'summary' => $this->pick($raw['summary'] ?? []) ?: str($this->pick($raw['body'] ?? []))->limit(160)->value(),
            'category' => $raw['category'] ?? null,
            'image' => $raw['image_url'] ?? null,
            'url' => $raw['url'] ?? null,
            'featured' => (bool) ($raw['is_featured'] ?? false),
            'date' => $date instanceof \DateTimeInterface ? Carbon::instance($date)->toDateString() : null,
        ];

        foreach (['button_label', 'button2_label', 'duration'] as $key) {
            $item[$key] = $this->pick($raw[$key] ?? []);
        }
        foreach (['button2_url', 'icon', 'author', 'publication', 'approved_by'] as $key) {
            $item[$key] = $raw[$key] ?? null;
        }

        $item['can_read'] = ($raw['has_file'] ?? false) && ($raw['allow_read'] ?? false);
        $item['can_download'] = ($raw['has_file'] ?? false) && ($raw['allow_download'] ?? false);

        if ($withBody) {
            $item['body'] = $this->pick($raw['body'] ?? []);
        }

        return $item;
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<array<string, mixed>>
     */
    public function presentMany(string $type, Builder $query): array
    {
        return array_values($query->get()->map(fn (Model $record): array => $this->present($type, $record))->all());
    }

    /** Current language first, then Urdu, English, Arabic. */
    public function pick(mixed $values): string
    {
        if (! is_array($values)) {
            return '';
        }

        foreach ([app()->getLocale(), ...self::LOCALES] as $locale) {
            if (filled($values[$locale] ?? null)) {
                return (string) $values[$locale];
            }
        }

        return '';
    }

    /** Keeps Urdu and Arabic letters, which Str::slug would strip. */
    public function slug(int $id, string $title): string
    {
        $words = trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', mb_strtolower($title)), '-');

        return rtrim($id.'-'.mb_substr($words, 0, 60), '-');
    }
}
