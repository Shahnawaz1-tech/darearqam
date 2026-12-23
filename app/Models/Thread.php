<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A discussion of one class.
 *
 * @property int $id
 * @property int $class_id
 * @property string $title
 * @property int|null $author_id
 * @property CarbonImmutable|null $created_at
 * @property-read MadrasaClass|null $class
 * @property-read User|null $author
 * @property-read ThreadMessage|null $latestMessage
 */
class Thread extends TenantOwnedModel
{
    protected $fillable = ['class_id', 'title', 'author_id', 'tag'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return HasMany<ThreadMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ThreadMessage::class);
    }

    /** @return HasOne<ThreadMessage, $this> */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(ThreadMessage::class)->latestOfMany();
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * The discussion with the newest message first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->with(['class:id,name,tenant_id', 'author:id,name', 'latestMessage.author:id,name'])
            ->withCount('messages')->orderByDesc('updated_at')->orderByDesc('id');
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'className' => $this->class?->name,
            'author' => $this->author?->name,
            'last' => $this->latestMessage === null ? null : str($this->latestMessage->body)->limit(140)->toString(),
            'lastAuthor' => $this->latestMessage?->author?->name,
            'at' => ($this->latestMessage->created_at ?? $this->created_at)?->toIso8601String(),
            'messages' => (int) ($this->getAttribute('messages_count') ?? $this->messages()->count()),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function conversation(User $reader): array
    {
        return array_values($this->messages()->with('author:id,name')->orderBy('id')->get()
            ->map(fn (ThreadMessage $message): array => [
                'id' => $message->id,
                'author' => $message->author?->name,
                'body' => $message->body,
                'sentAt' => $message->created_at?->toIso8601String(),
                'mine' => $message->author_id === $reader->id,
                'staff' => $message->tag === ThreadMessage::STAFF,
            ])->all());
    }
}
