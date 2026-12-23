<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A title. The library owns numbered copies of it.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string $title
 * @property string|null $author
 * @property string|null $category
 * @property string|null $language
 * @property string|null $publisher
 * @property string|null $shelf
 */
class LibraryBook extends TenantOwnedModel
{
    protected $fillable = [
        'branch_id', 'title', 'author', 'category', 'language', 'publisher', 'shelf', 'created_by_name',
    ];

    protected function casts(): array
    {
        return ['branch_id' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<LibraryCopy, $this> */
    public function copies(): HasMany
    {
        return $this->hasMany(LibraryCopy::class, 'book_id');
    }
}
