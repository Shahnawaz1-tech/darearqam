<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One edition of a syllabus. A draft can be changed; a published one is taught
 * from and keeps its outline for good.
 *
 * @property int $id
 * @property int $syllabus_id
 * @property int $number
 * @property string $status See STATUSES.
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $target_on
 * @property bool $revision_counts
 * @property string|null $change_note
 * @property CarbonImmutable|null $published_at
 * @property-read Syllabus $syllabus
 * @property-read User|null $publisher
 */
class SyllabusVersion extends TenantOwnedModel
{
    public const STATUSES = ['draft', 'published', 'superseded'];

    protected $fillable = [
        'syllabus_id', 'number', 'status', 'starts_on', 'target_on', 'revision_counts',
        'change_note', 'created_by', 'published_by', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'starts_on' => 'date', 'target_on' => 'date',
            'revision_counts' => 'boolean', 'published_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** @return BelongsTo<Syllabus, $this> */
    public function syllabus(): BelongsTo
    {
        return $this->belongsTo(Syllabus::class);
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** @return HasMany<SyllabusItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SyllabusItem::class, 'version_id')->orderBy('position')->orderBy('id');
    }
}
