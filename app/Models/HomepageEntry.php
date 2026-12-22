<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * A piece of public website content. The allowed types and their fields are
 * declared in App\Support\Homepage\EntryTypes.
 *
 * @property int $id
 * @property string $type
 * @property array<string, string|null> $title
 * @property array<string, string|null>|null $summary
 * @property array<string, string|null>|null $body
 * @property string|null $category
 * @property string|null $image_path
 * @property string|null $file_path
 * @property string|null $url
 * @property array<string, mixed>|null $meta
 * @property int $sort
 * @property bool $is_published
 * @property bool $is_featured
 * @property Carbon|null $published_at
 */
class HomepageEntry extends TenantOwnedModel
{
    protected $fillable = [
        'type', 'title', 'summary', 'body', 'category', 'image_path', 'file_path',
        'url', 'meta', 'sort', 'is_published', 'is_featured', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'summary' => 'array',
            'body' => 'array',
            'meta' => 'array',
            'sort' => 'integer',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
