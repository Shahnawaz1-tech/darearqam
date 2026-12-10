<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificateVerificationLog extends TenantOwnedModel
{
    public $timestamps = true;

    protected $fillable = [
        'certificate_id', 'ip_hash', 'user_agent_hash',
    ];

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(StudentCertificate::class, 'certificate_id');
    }
}
