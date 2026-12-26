<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** @property Carbon|null $issue_date */
class StudentCertificate extends TenantOwnedModel
{
    protected $fillable = [
        'student_id', 'template_id', 'certificate_number', 'type', 'title',
        'content', 'data', 'verification_token', 'issue_date',
        'principal_name', 'issued_by',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'issue_date' => 'date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function verificationLogs(): HasMany
    {
        return $this->hasMany(CertificateVerificationLog::class, 'certificate_id');
    }
}
