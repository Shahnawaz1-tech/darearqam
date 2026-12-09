<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdmissionApplicationAuditLog extends TenantOwnedModel
{
    protected $table = 'admission_audit_logs';

    protected $fillable = [
        'admission_application_id',
        'actor_id',
        'action',
        'previous_status',
        'new_status',
        'changed_fields',
        'remarks',
    ];

    protected function casts(): array
    {
        return ['changed_fields' => 'array'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }
}
