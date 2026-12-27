<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Model;

/**
 * A platform-level demo, pricing or contact request from the public website.
 */
class DemoRequest extends Model
{
    use OnPlatform;

    public const TYPES = ['demo', 'pricing', 'contact'];

    public const STATUSES = ['new', 'in_progress', 'resolved'];

    protected $fillable = [
        'type', 'madrasa_name', 'contact_name', 'email', 'phone', 'city',
        'branches', 'message', 'locale', 'status', 'handled_by_id', 'handled_at',
    ];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime', 'branches' => 'integer'];
    }
}
