<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Model;

/**
 * Platform-wide public website content, one JSON document per key.
 */
class SiteSetting extends Model
{
    use OnPlatform;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value', 'updated_by_id'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
