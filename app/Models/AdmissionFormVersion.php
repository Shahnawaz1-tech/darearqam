<?php

namespace App\Models;

/**
 * The admission form as the madrasa set it up on one day. Saving the form again
 * adds a version; the newest one is in use.
 *
 * @property int $id
 * @property int $version
 * @property array{sections: list<array<string, mixed>>} $definition
 */
class AdmissionFormVersion extends TenantOwnedModel
{
    protected $fillable = ['version', 'definition', 'published_by_id'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'version' => 'integer'];
    }
}
