<?php

namespace App\Models;

/**
 * A program the madrasa added itself, such as a course the built-in list lacks.
 *
 * @property int $id
 * @property string $name
 * @property string $behaves_like A key of SyllabusCatalog::PROGRAMS.
 * @property string $measure
 * @property string|null $unit_label
 * @property bool $is_active
 * @property int|null $created_by
 */
class SyllabusProgram extends TenantOwnedModel
{
    protected $fillable = ['name', 'behaves_like', 'measure', 'unit_label', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
