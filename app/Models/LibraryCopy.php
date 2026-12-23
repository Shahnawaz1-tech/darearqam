<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One physical book with its own number.
 *
 * @property int $id
 * @property int $book_id
 * @property string $number
 * @property string $status
 */
class LibraryCopy extends TenantOwnedModel
{
    public const STATUSES = ['available', 'lost', 'withdrawn'];

    protected $fillable = ['book_id', 'number', 'status'];

    protected function casts(): array
    {
        return ['book_id' => 'integer'];
    }

    /** @return BelongsTo<LibraryBook, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'book_id');
    }

    /** @return HasMany<LibraryLoan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(LibraryLoan::class, 'copy_id');
    }

    /** @return HasOne<LibraryLoan, $this> The loan it is out on now, if any. */
    public function openLoan(): HasOne
    {
        return $this->hasOne(LibraryLoan::class, 'copy_id')->whereNull('returned_on');
    }
}
