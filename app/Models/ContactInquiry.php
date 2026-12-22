<?php

namespace App\Models;

class ContactInquiry extends TenantOwnedModel
{
    protected $fillable = ['name', 'email', 'phone', 'topic', 'message', 'status', 'handled_by_id', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}
