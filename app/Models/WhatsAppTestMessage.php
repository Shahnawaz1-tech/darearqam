<?php

namespace App\Models;

class WhatsAppTestMessage extends TenantOwnedModel
{
    protected $table = 'whatsapp_test_messages';

    protected $fillable = [
        'request_id', 'recipient', 'template', 'body', 'status', 'provider_reference', 'detail',
    ];
}
