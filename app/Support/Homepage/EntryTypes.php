<?php

namespace App\Support\Homepage;

use App\Models\GalleryImage;
use App\Models\HomepageEntry;
use App\Models\Notice;

/**
 * Every editable content type and its fields. The same definition drives the
 * admin form and its validation.
 *
 * Field kinds: i18n, i18n_long, string, long, number, url, bool, select,
 * datetime, image, file.
 */
final class EntryTypes
{
    public const ARTICLE_CATEGORIES = ['quran', 'hadith', 'fiqh', 'education', 'character', 'history', 'research'];

    public const NEWS_CATEGORIES = ['general', 'admission', 'news', 'event', 'urgent', 'exam', 'holiday', 'fee'];

    public const GALLERY_CATEGORIES = ['campus', 'education', 'events', 'convocation', 'students', 'programs', 'quran'];

    public const STAT_SOURCES = ['manual', 'students', 'teachers', 'classes', 'departments', 'branches', 'years'];

    public const ICONS = ['mosque', 'book', 'graduation', 'form', 'library', 'phone', 'users', 'star'];

    /** Types with their own public list and detail pages, keyed by URL segment. */
    public const SECTIONS = [
        'departments' => 'department',
        'news' => 'news',
        'questions' => 'question',
        'articles' => 'article',
        'library' => 'book',
        'gallery' => 'gallery',
    ];

    /** @return array<string, array{label: string, fields: list<array<string, mixed>>}> */
    public static function all(): array
    {
        $f = fn (string $key, string $label, string $kind, array $extra = []): array => ['key' => $key, 'label' => __($label), 'kind' => $kind] + $extra;
        $title = $f('title', 'Title', 'i18n', ['required' => true]);
        $summary = $f('summary', 'Short description', 'i18n_long');
        $body = $f('body', 'Full text', 'i18n_long', ['max' => 30000]);
        $image = $f('image', 'Image', 'image');
        $sort = $f('sort', 'Order (lowest first)', 'number');
        $published = $f('is_published', 'Published', 'bool');
        $featured = $f('is_featured', 'Featured', 'bool');
        $date = $f('published_at', 'Publish date (a future date schedules it)', 'datetime');

        return [
            'slide' => ['label' => __('Hero slides'), 'fields' => [
                $title, $summary, $image,
                $f('button_label', 'First button text', 'i18n'), $f('url', 'First button link', 'url'),
                $f('button2_label', 'Second button text', 'i18n'), $f('button2_url', 'Second button link', 'url'),
                $sort, $published,
            ]],
            'service' => ['label' => __('Quick services'), 'fields' => [
                $title, $summary, $f('icon', 'Icon', 'select', ['options' => self::ICONS]),
                $f('url', 'Link', 'url', ['required' => true]), $sort, $published,
            ]],
            'stat' => ['label' => __('Statistics'), 'fields' => [
                $title,
                $f('source', 'Value comes from', 'select', ['options' => self::STAT_SOURCES, 'required' => true]),
                $f('value', 'Number (only for "manual")', 'number'),
                $sort, $published,
            ]],
            'department' => ['label' => __('Departments'), 'fields' => [
                $title, $summary, $body, $f('duration', 'Course duration', 'i18n'), $image, $sort, $published, $featured,
            ]],
            'news' => ['label' => __('News & announcements'), 'fields' => [
                $title, $summary, $body, $f('category', 'Category', 'select', ['options' => self::NEWS_CATEGORIES, 'required' => true]),
                $image, $date, $published, $featured,
            ]],
            'question' => ['label' => __('Questions & answers'), 'fields' => [
                $f('title', 'Question', 'i18n', ['required' => true]), $summary,
                $f('body', 'Answer', 'i18n_long', ['max' => 30000]),
                $f('approved_by', 'Approving scholar (required to publish)', 'string'),
                $f('category', 'Category', 'string'), $date, $published, $featured,
            ]],
            'article' => ['label' => __('Articles & research'), 'fields' => [
                $title, $summary, $body, $f('category', 'Category', 'select', ['options' => self::ARTICLE_CATEGORIES, 'required' => true]),
                $f('author', 'Author', 'string'), $image, $date, $published, $featured,
            ]],
            'book' => ['label' => __('Books & library'), 'fields' => [
                $title, $summary, $f('author', 'Author', 'string'), $f('publication', 'Publication details', 'string'),
                $f('category', 'Category', 'string'), $image,
                $f('file', 'PDF (max 20 MB)', 'file'),
                $f('allow_read', 'Visitors may read online', 'bool'),
                $f('allow_download', 'Visitors may download', 'bool'),
                $sort, $published, $featured,
            ]],
            'gallery' => ['label' => __('Photo gallery'), 'fields' => [
                $f('title', 'Caption', 'i18n', ['required' => true]),
                $f('category', 'Category', 'select', ['options' => self::GALLERY_CATEGORIES, 'required' => true]),
                $f('image', 'Photo', 'image', ['required' => true]), $sort, $published,
            ]],
        ];
    }

    /**
     * News and gallery reuse the existing notices and gallery_images tables.
     *
     * @return class-string<HomepageEntry|Notice|GalleryImage>
     */
    public static function model(string $type): string
    {
        return match ($type) {
            'news' => Notice::class,
            'gallery' => GalleryImage::class,
            default => HomepageEntry::class,
        };
    }
}
