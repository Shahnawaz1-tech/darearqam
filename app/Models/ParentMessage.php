<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A message between the madrasa and a student's parents. The first message has
 * no replied_to_id; every answer points to that first message.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $class_id
 * @property int $student_id
 * @property int|null $sender_id
 * @property string $guardian_name
 * @property string $subject
 * @property string $body
 * @property string $direction "in" from a parent, "out" from the madrasa
 * @property CarbonImmutable|null $read_at when the other side opened it
 * @property int|null $replied_to_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Student|null $student
 * @property-read User|null $sender
 * @property-read ParentMessage|null $latestReply
 */
class ParentMessage extends TenantOwnedModel
{
    protected $fillable = [
        'class_id', 'student_id', 'sender_id', 'guardian_name', 'channel',
        'subject', 'body', 'direction', 'read_at', 'replied_to_id',
    ];

    protected function casts(): array
    {
        return ['read_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** @return HasMany<self, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'replied_to_id');
    }

    /** @return HasOne<self, $this> */
    public function latestReply(): HasOne
    {
        return $this->hasOne(self::class, 'replied_to_id')->latestOfMany();
    }

    /** @param Builder<self> $query */
    public function scopeConversations(Builder $query): void
    {
        $query->whereNull('parent_messages.replied_to_id');
    }

    /**
     * The last word was the parent's.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->where(fn (Builder $waiting) => $waiting
            ->where(fn (Builder $new) => $new->where('parent_messages.direction', 'in')->whereDoesntHave('replies'))
            ->orWhereHas('latestReply', fn (Builder $reply) => $reply->where('direction', 'in')));
    }
}
