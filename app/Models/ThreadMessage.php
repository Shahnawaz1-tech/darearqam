<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $thread_id
 * @property int|null $author_id
 * @property string $body
 * @property string $tag
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $author
 */
class ThreadMessage extends TenantOwnedModel
{
    /** Values of the tag column: who wrote the message. */
    public const STAFF = 'answer';

    public const STUDENT = 'question';

    protected $fillable = ['thread_id', 'author_id', 'body', 'tag'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
