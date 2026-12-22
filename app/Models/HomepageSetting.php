<?php

namespace App\Models;

/**
 * One JSON document of public website settings per madrasa.
 *
 * @property array<string, mixed>|null $content
 * @property int|null $updated_by_id
 */
class HomepageSetting extends TenantOwnedModel
{
    protected $fillable = ['content', 'updated_by_id'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
