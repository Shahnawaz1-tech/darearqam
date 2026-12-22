<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Database\QueryException;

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
        SiteSetting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => $content, 'updated_by_id' => $user->getKey()],
        );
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
