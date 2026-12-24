<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a person was told, and what became of the phone message.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type A SyllabusSettings::ALERTS key.
 * @property string $alert_key
 * @property string $title
 * @property string $message
 * @property string $action_url
 * @property string|null $channel whatsapp or sms. Without one it is only shown in the app.
 * @property string|null $delivery_status queued, sent, failed or skipped. Sent means the provider accepted it.
 * @property string|null $delivery_detail
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class SyllabusAlert extends TenantOwnedModel
{
    protected $fillable = [
        'user_id', 'type', 'alert_key', 'title', 'message', 'action_url',
        'channel', 'delivery_status', 'delivery_detail', 'sent_at', 'read_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
