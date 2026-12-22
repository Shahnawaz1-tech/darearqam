<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Scopes\TenantScope;

class Exam extends Model
{

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    use BelongsToTenant;

    protected $fillable = [
        'class_id', 'title', 'type', 'exam_date', 'session', 'academic_year',
        'starts_at', 'ends_at', 'hall', 'is_published', 'published_at', 'is_demo',
        'result_rules', 'cancelled_at', 'cancel_reason', 'datesheet_announced_at',
    ];

    protected $casts = [
        'exam_date'    => 'date',
        'is_published' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'published_at' => 'datetime',
        'result_rules' => 'array',
        'cancelled_at' => 'datetime',
        'datesheet_announced_at' => 'datetime',
    ];

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /**
     * @param  Builder<Exam>  $query
     * @return Builder<Exam>
     */
    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }
}
