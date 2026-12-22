<?php

namespace App\Models;

use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $label
 * @property string $category
 * @property string $path
 * @property string $layout
 * @property int $sort
 * @property bool $is_published
 * @property array<string, array<string, string|null>>|null $translations
 */
class GalleryImage extends TenantOwnedModel
{
    protected $fillable = ['label', 'category', 'path', 'layout', 'sort', 'is_published', 'translations'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'is_published' => 'boolean', 'translations' => 'array'];
    }

    /** @return array{id:int,label:string,category:string,layout:string,url:string} */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'category' => $this->category,
            'layout' => $this->layout,
            'url' => Storage::disk('public')->url($this->path),
        ];
    }
}
