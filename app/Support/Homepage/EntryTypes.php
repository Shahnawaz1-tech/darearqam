<?php

namespace App\Support\Homepage;

use App\Models\GalleryImage;
use App\Models\HomepageEntry;
use App\Models\Notice;
use App\Models\PositionHolder;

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

    public const EXAMS = ['internal', 'wifaq'];

    /** Shown in the order the madrasa chooses. The others go by date or by rank. */
    public const SORTABLE = ['slide', 'service', 'stat', 'department', 'book', 'gallery'];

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
        $published = $f('is_published', 'Published', 'bool');
        $featured = $f('is_featured', 'Featured', 'bool');
        $date = $f('published_at', 'Publish date (a future date schedules it)', 'datetime');

        return [
            'slide' => ['label' => __('Hero slides'), 'fields' => [
                $title, $summary, $image,
                $f('button_label', 'First button text', 'i18n'), $f('url', 'First button link', 'url'),
                $f('button2_label', 'Second button text', 'i18n'), $f('button2_url', 'Second button link', 'url'),
                $published,
            ]],
            'service' => ['label' => __('Quick services'), 'fields' => [
                $title, $summary, $f('icon', 'Icon', 'select', ['options' => self::ICONS]),
                $f('url', 'Link', 'url', ['required' => true]), $published,
            ]],
            'stat' => ['label' => __('Statistics'), 'fields' => [
                $title,
                $f('source', 'Value comes from', 'select', ['options' => self::STAT_SOURCES, 'required' => true]),
                $f('value', 'Number (only for "manual")', 'number'),
                $published,
            ]],
            'department' => ['label' => __('Departments'), 'fields' => [
                $title, $summary, $body, $f('duration', 'Course duration', 'i18n'), $image, $published, $featured,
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
                $published, $featured,
            ]],
            'gallery' => ['label' => __('Photo gallery'), 'fields' => [
                $f('title', 'Caption', 'i18n', ['required' => true]),
                $f('category', 'Category', 'select', ['options' => self::GALLERY_CATEGORIES, 'required' => true]),
                $f('image', 'Photo', 'image', ['required' => true]), $published,
            ]],
            'holder' => ['label' => __('Position holders'), 'fields' => [
                $f('name', 'Student name', 'string', ['required' => true]),
                $f('father', 'Father name', 'string'),
                $f('course', 'Class or darja', 'string', ['required' => true]),
                $f('exam', 'Exam', 'select', ['options' => self::EXAMS, 'required' => true]),
                $f('rank', 'Position', 'number', ['required' => true, 'min' => 1, 'max' => 100]),
                $f('marks', 'Marks obtained', 'number', ['required' => true, 'max' => 100000]),
                $f('total', 'Total marks', 'number', ['required' => true, 'min' => 1, 'max' => 100000]),
                $f('quote', 'A few words of the student', 'long'),
                $image, $published, $featured,
            ]],
        ];
    }

    /**
     * What an entry still needs before visitors may read it. A religious answer is
     * never published without the scholar who approved it.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, string> The message for each box
     */
    public static function missingToPublish(string $type, array $entry): array
    {
        if ($type !== 'question') {
            return [];
        }

        return array_filter([
            'approved_by' => blank($entry['approved_by'] ?? null) ? __('Enter the scholar who approved this answer before publishing.') : '',
            'body.ur' => array_filter((array) ($entry['body'] ?? [])) === [] ? __('Write the answer before publishing.') : '',
        ]);
    }

    /**
     * News, gallery and position holders keep their own, older tables.
     *
     * @return class-string<HomepageEntry|Notice|GalleryImage|PositionHolder>
     */
    public static function model(string $type): string
    {
        return match ($type) {
            'news' => Notice::class,
            'gallery' => GalleryImage::class,
            'holder' => PositionHolder::class,
            default => HomepageEntry::class,
        };
    }
}
