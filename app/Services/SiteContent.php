<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Editable public website content. Every text is optional: an empty value means
 * the frontend shows its translated default. Nothing is invented here, so
 * contact details and legal text stay empty until the platform admin adds them.
 */
class SiteContent
{
    private const KEY = 'public_site';

    public const LOCALES = ['en', 'ur', 'ar'];

    /** Localised fields and their maximum length. */
    public const TEXTS = [
        'hero_title' => 120,
        'hero_subtitle' => 300,
        'primary_cta' => 40,
        'secondary_cta' => 40,
        'announcement' => 200,
        'contact_address' => 300,
        'footer_text' => 300,
        'privacy' => 30000,
        'terms' => 30000,
    ];

    /** @return array<string, mixed> */
    public function all(): array
    {
        try {
            $stored = SiteSetting::query()->find(self::KEY)?->getAttribute('value') ?? [];
        } catch (QueryException $exception) {
            // The public site must still render before the migration has run.
            report($exception);
            $stored = [];
        }

        $content = [];
        foreach (array_keys(self::TEXTS) as $field) {
            foreach (self::LOCALES as $locale) {
                $content[$field][$locale] = (string) ($stored[$field][$locale] ?? '');
            }
        }

        $content['announcement_enabled'] = (bool) ($stored['announcement_enabled'] ?? false);
        $content['contact_email'] = (string) ($stored['contact_email'] ?? '');
        $content['contact_phone'] = (string) ($stored['contact_phone'] ?? '');
        $content['features'] = $this->features($stored['features'] ?? []);

        return $content;
    }

    /** @param array<string, mixed> $content */
    public function save(array $content, User $user): void
    {
        DB::transaction(function () use ($content, $user): void {
            $before = $this->all();
            SiteSetting::query()->updateOrCreate(
                ['key' => self::KEY],
                ['value' => $content, 'updated_by_id' => $user->getKey()],
            );
            $changes = $this->changes($before, $this->all());

            if ($changes !== []) {
                PlatformAuditLog::record($user, 'site_changed', null, $changes);
            }
        });
    }

    /**
     * What a save changed. Long texts are shortened: the log says that the
     * privacy policy changed, it does not keep a second copy of it.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{0: string|bool, 1: string|bool}>
     */
    private function changes(array $before, array $after): array
    {
        $flat = function (array $content): array {
            $features = array_map(
                fn (array $item): string => $item['visible'] ? $item['key'] : "({$item['key']})",
                $content['features'],
            );

            return [...Arr::dot(Arr::except($content, 'features')), 'features' => implode(', ', $features)];
        };
        $before = $flat($before);
        $changes = [];

        foreach ($flat($after) as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = array_map(
                    fn (string|bool $text): string|bool => is_string($text) ? Str::limit($text, 100) : $text,
                    [$before[$field], $value],
                );
            }
        }

        return $changes;
    }

    /**
     * Stored order and visibility, limited to modules that are still advertised.
     * Newly added modules appear at the end, visible.
     *
     * @return list<array{key: string, visible: bool}>
     */
    private function features(mixed $stored): array
    {
        $available = (array) config('site.features', []);
        $features = [];

        foreach (is_array($stored) ? $stored : [] as $item) {
            $key = $item['key'] ?? null;
            if (in_array($key, $available, true)) {
                $features[$key] = ['key' => $key, 'visible' => (bool) ($item['visible'] ?? true)];
            }
        }

        foreach ($available as $key) {
            $features[$key] ??= ['key' => $key, 'visible' => true];
        }

        return array_values($features);
    }
}
