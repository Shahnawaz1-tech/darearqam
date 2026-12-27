<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Scopes\TenantScope;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $title
 * @property string|null $body
 * @property string $type
 * @property array<string, array<string, string|null>>|null $translations
 * @property string|null $image_path
 * @property bool $is_featured
 * @property bool $is_published
 * @property \Illuminate\Support\Carbon|null $published_at
 * @property int|null $created_by
 */
class Notice extends Model
{

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        // Editing the plain title or body (Notices screen) replaces the website's
        // translations of it, so the website never keeps showing the old text.
        static::updating(function (self $notice): void {
            if ($notice->isDirty('translations')) {
                return;
            }
            $translations = $notice->translations;
            foreach (['title', 'body'] as $field) {
                if ($notice->isDirty($field)) {
                    unset($translations[$field]);
                }
            }
            $notice->translations = $translations;
        });
    }

    use BelongsToTenant;

    protected $fillable = ['title', 'body', 'type', 'is_published', 'published_at', 'created_by', 'is_demo', 'translations', 'image_path', 'is_featured'];

    protected $casts = [
        'is_published' => 'boolean',
        'published_at' => 'date',
        'translations' => 'array',
        'is_featured' => 'boolean',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /**
     * What a teacher of these classes reads, the newest first. A notice for one
     * class is for the teachers of that class.
     *
     * @param  Builder<self>  $query
     * @param  Collection<int, mixed>  $classIds
     * @return Builder<self>
     */
    public function scopeForTeacher(Builder $query, Collection $classIds): Builder
    {
        return $query->where('is_published', true)
            ->where(fn (Builder $for) => $for->whereIn('audience', ['all', 'students'])
                ->orWhere(fn (Builder $class) => $class->where('audience', 'class')->whereIn('class_id', $classIds)))
            ->orderByDesc('published_at')->orderByDesc('id');
    }
}
