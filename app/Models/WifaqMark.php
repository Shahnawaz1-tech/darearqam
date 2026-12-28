<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a student got in one subject of a Wifaq exam.
 *
 * @property int $id
 * @property int $wifaq_entry_id
 * @property int $wifaq_paper_id
 * @property int|null $marks_obtained
 * @property bool $is_absent
 * @property-read WifaqPaper|null $paper
 */
class WifaqMark extends TenantOwnedModel
{
    protected $fillable = ['wifaq_entry_id', 'wifaq_paper_id', 'marks_obtained', 'is_absent'];

    protected function casts(): array
    {
        return ['wifaq_entry_id' => 'integer', 'wifaq_paper_id' => 'integer', 'marks_obtained' => 'integer', 'is_absent' => 'boolean'];
    }

    /** @return BelongsTo<WifaqPaper, $this> */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(WifaqPaper::class, 'wifaq_paper_id');
    }
}
