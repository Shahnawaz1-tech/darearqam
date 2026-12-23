<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff member named to run the library.
 *
 * @property int $id
 * @property int $user_id
 */
class LibraryLibrarian extends TenantOwnedModel
{
    protected $fillable = ['user_id', 'named_by_name'];

    protected function casts(): array
    {
        return ['user_id' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
