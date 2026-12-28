<?php

namespace App\Services;

use App\Models\HomepageSetting;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Site-wide website settings for the current tenant. Everything starts empty:
 * the website hides what has not been filled in rather than inventing it.
 */
class HomepageSettings
{
    /** Homepage sections in default order. Questions stay off until a madrasa runs a Dar-ul-Ifta. */
    public const SECTIONS = [
        'hero', 'services', 'about', 'stats', 'departments', 'news', 'questions', 'articles',
        'library', 'prayer', 'gallery', 'results', 'achievers', 'app', 'contact',
    ];

    public const PAGES = ['admissions', 'academics', 'privacy', 'terms'];

    public const SOCIALS = ['facebook', 'youtube', 'twitter', 'instagram', 'tiktok'];

    /** Settings that hold an uploaded image path, keyed by upload slot. */
    public const IMAGES = ['about' => 'about.image_path', 'founder' => 'about.founder_image_path', 'app' => 'app.image_path'];

    /** Internal paths, anchors, https, tel and mailto only: never javascript: or //host. */
    public const URL_RULE = 'regex:~^(/(?![/\\\\])|#|https://|tel:|mailto:)[^\s\\\\]*$~';

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        $blank = ['ur' => '', 'en' => '', 'ar' => ''];

        return [
            'identity' => ['name' => $blank, 'tagline' => $blank, 'intro' => $blank],
            'announcement' => ['enabled' => false, 'text' => $blank, 'url' => ''],
            'social' => array_fill_keys(self::SOCIALS, ''),
            'contact' => ['address' => $blank, 'hours' => $blank, 'phone' => '', 'whatsapp' => '', 'email' => '', 'map_embed_url' => ''],
            'nav' => $this->defaultNav(),
            'sections' => array_map(fn (string $key): array => ['key' => $key, 'enabled' => $key !== 'questions'], self::SECTIONS),
            'about' => [
                'intro' => $blank, 'history' => $blank, 'mission' => $blank, 'vision' => $blank, 'founder' => $blank,
                'established' => '', 'image_path' => null, 'founder_image_path' => null,
            ],
            'pages' => array_fill_keys(self::PAGES, $blank),
            'prayer' => ['latitude' => null, 'longitude' => null, 'timezone' => 'Asia/Karachi', 'city' => $blank, 'method' => 'karachi', 'asr' => 'hanafi', 'hijri_offset' => 0],
            'app' => ['description' => $blank, 'play_url' => '', 'store_url' => '', 'image_path' => null],
            'footer' => ['text' => $blank],
            'seo' => ['title' => $blank, 'description' => $blank],
        ];
    }

    /** @return array<string, mixed> */
    public function get(): array
    {
        $stored = HomepageSetting::query()->first()->content ?? [];
        $settings = $this->defaults();

        foreach ($settings as $group => $default) {
            if (! array_key_exists($group, $stored)) {
                continue;
            }
            // Lists are replaced as a whole; groups are merged so new keys get defaults.
            $settings[$group] = array_is_list($default) ? $stored[$group] : array_replace($default, $stored[$group]);
        }

        // Sections added after the order was saved appear at the end.
        $known = array_column($settings['sections'], 'key');
        foreach ($this->defaults()['sections'] as $section) {
            if (! in_array($section['key'], $known, true)) {
                $settings['sections'][] = $section;
            }
        }

        return $settings;
    }

    /** @param array<string, mixed> $settings */
    public function save(array $settings, User $user): void
    {
        $record = HomepageSetting::query()->first() ?? new HomepageSetting;
        $record->fill(['content' => $settings, 'updated_by_id' => $user->getKey()])->save();
    }

    /**
     * Validation for the whole settings form. Image paths are never accepted
     * from the request; they change only through the upload endpoint.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $url = ['nullable', 'string', 'max:500', self::URL_RULE];
        $https = ['nullable', 'string', 'max:500', 'url:https'];
        $phone = ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9()\-\s]{7,30}$/'];

        $rules = [
            'announcement.enabled' => ['required', 'boolean'],
            'announcement.url' => $url,
            'contact.phone' => $phone,
            'contact.whatsapp' => $phone,
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.map_embed_url' => ['nullable', 'string', 'max:1000', 'regex:~^https://(www\.google\.com/maps/embed|maps\.google\.com/maps|www\.openstreetmap\.org/export/embed)[^\s"<>]*$~'],
            'nav' => ['present', 'array', 'max:12'],
            'nav.*.url' => ['required', 'string', 'max:500', self::URL_RULE],
            'nav.*.children' => ['nullable', 'array', 'max:12'],
            'nav.*.children.*.url' => ['required', 'string', 'max:500', self::URL_RULE],
            'sections' => ['required', 'array'],
            'sections.*.key' => ['required', 'distinct', Rule::in(self::SECTIONS)],
            'sections.*.enabled' => ['required', 'boolean'],
            'about.established' => ['nullable', 'date', 'before_or_equal:today'],
            'prayer.latitude' => ['nullable', 'numeric', 'between:-65,65', 'required_with:prayer.longitude'],
            'prayer.longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:prayer.latitude'],
            'prayer.timezone' => ['required', 'timezone:all'],
            'prayer.method' => ['required', Rule::in(array_keys(PrayerTimes::METHODS))],
            'prayer.asr' => ['required', Rule::in(['hanafi', 'standard'])],
            'prayer.hijri_offset' => ['required', 'integer', 'between:-2,2'],
            'app.play_url' => $https,
            'app.store_url' => $https,
        ];

        foreach (self::SOCIALS as $network) {
            $rules["social.{$network}"] = $https;
        }

        $localized = [
            'identity.name' => 120, 'identity.tagline' => 200, 'identity.intro' => 600, 'announcement.text' => 250,
            'contact.address' => 300, 'contact.hours' => 200, 'nav.*.label' => 60, 'nav.*.children.*.label' => 60,
            'about.intro' => 3000, 'about.history' => 20000, 'about.mission' => 3000, 'about.vision' => 3000,
            'about.founder' => 5000, 'prayer.city' => 80, 'app.description' => 500, 'footer.text' => 500,
            'seo.title' => 120, 'seo.description' => 300, 'sections.*.title' => 80, 'sections.*.text' => 250,
        ];
        foreach (self::PAGES as $page) {
            $localized["pages.{$page}"] = 30000;
        }

        foreach ($localized as $field => $max) {
            $rules[$field] = ['nullable', 'array:ur,en,ar'];
            foreach (HomepageContent::LOCALES as $locale) {
                $rules["{$field}.{$locale}"] = ['nullable', 'string', 'max:'.$max];
            }
        }

        // A menu item without words would be a gap in the menu.
        foreach (['nav.*.label', 'nav.*.children.*.label'] as $label) {
            array_unshift($rules["{$label}.ur"], "required_without_all:{$label}.en,{$label}.ar");
        }

        return $rules;
    }

    /** @return array<string, string> What people read when a value is refused, without the names of the program. */
    public function messages(): array
    {
        $link = __('Choose a page of the website, or write an address that starts with https://.');
        $phone = __('Write the number with digits, for example +92 300 1234567.');

        return [
            'regex' => $link,
            'nav.*.url.required' => $link,
            'nav.*.children.*.url.required' => $link,
            'contact.phone.regex' => $phone,
            'contact.whatsapp.regex' => $phone,
            'contact.map_embed_url.regex' => __('Paste the code that Google Maps gives under “Embed a map”.'),
            'url' => __('Write the full address, starting with https://.'),
            'required_without_all' => __('Write this in at least one language.'),
            'max.string' => __('This text is too long. The most is :max letters.'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'contact.email' => __('Email'),
            'about.established' => __('Date'),
            'prayer.timezone' => __('Time zone'),
            'prayer.latitude' => __('Latitude'),
            'prayer.longitude' => __('Longitude'),
        ];
    }

    /** @return array<string, mixed> The rules for the prayer place alone, which the madrasa's own details also hold. */
    public function prayerRules(): array
    {
        return $this->rulesFor(['prayer']);
    }

    /**
     * The rules of some groups. Each part of the website screen saves its own.
     *
     * @param  list<string>  $groups
     * @return array<string, mixed>
     */
    public function rulesFor(array $groups): array
    {
        return array_filter($this->rules(), fn (string $field): bool => in_array(explode('.', $field)[0], $groups, true), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<array<string, mixed>> */
    public function defaultNav(): array
    {
        $item = fn (string $ur, string $en, string $ar, string $url, array $children = []): array => [
            'label' => ['ur' => $ur, 'en' => $en, 'ar' => $ar], 'url' => $url, 'children' => $children,
        ];

        return [
            $item('صفحہ اول', 'Home', 'الرئيسية', '/madrasa'),
            $item('تعارف', 'Introduction', 'التعريف', '/madrasa/page/about'),
            $item('شعبہ جات', 'Departments', 'الأقسام', '/madrasa/departments'),
            $item('داخلہ', 'Admissions', 'القبول', '/madrasa/page/admissions'),
            $item('نظام تعلیم', 'Academic system', 'النظام التعليمي', '/madrasa/page/academics'),
            $item('مطبوعات', 'Publications', 'المنشورات', '/madrasa/library', [
                $item('کتب', 'Books', 'الكتب', '/madrasa/library'),
                $item('مضامین', 'Articles', 'المقالات', '/madrasa/articles'),
            ]),
            $item('میڈیا', 'Media', 'الإعلام', '/madrasa/gallery', [
                $item('تصاویر', 'Gallery', 'معرض الصور', '/madrasa/gallery'),
                $item('خبریں و اعلانات', 'News', 'الأخبار', '/madrasa/news'),
            ]),
            $item('رابطہ', 'Contact', 'اتصل بنا', '/madrasa/page/contact'),
        ];
    }
}
