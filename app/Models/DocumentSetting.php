<?php

namespace App\Models;

class DocumentSetting extends TenantOwnedModel
{
    protected $fillable = [
        'primary_color', 'accent_color', 'signature_name',
        'signature_title', 'stamp_path', 'certificate_templates',
    ];

    protected function casts(): array
    {
        return ['certificate_templates' => 'array'];
    }
}
