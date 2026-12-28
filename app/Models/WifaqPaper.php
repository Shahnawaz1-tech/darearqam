<?php

namespace App\Models;

/**
 * One subject of a Wifaq darja in one Hijri year.
 *
 * @property int $id
 * @property int $year
 * @property string $level
 * @property string $name
 * @property int $total_marks
 * @property int $position
 */
class WifaqPaper extends TenantOwnedModel
{
    protected $fillable = ['year', 'level', 'name', 'total_marks', 'position'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'total_marks' => 'integer', 'position' => 'integer'];
    }
}
