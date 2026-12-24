<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message to a family. "sent" means the mail server or provider took it;
 * whether the family read it is not known here.
 *
 * @property int $id
 * @property int $admission_application_id
 * @property string $event
 * @property string $channel
 * @property string|null $recipient
 * @property string|null $subject
 * @property string $body
 * @property string $status queued|sent|failed|skipped
 * @property int $attempts
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 */
class AdmissionMessage extends TenantOwnedModel
{
    public const CHANNELS = ['email', 'whatsapp', 'sms'];

    protected $attributes = ['status' => 'queued', 'attempts' => 0];

    protected $fillable = [
        'admission_application_id', 'event', 'channel', 'recipient', 'subject', 'body', 'status', 'attempts', 'provider_reference', 'error', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'attempts' => 'integer'];
    }

    /** @return BelongsTo<AdmissionApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }
}
