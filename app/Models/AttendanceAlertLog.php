<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One alert about one event, and what each channel answered.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $student_id
 * @property string $alert_type
 * @property Carbon $alert_date
 * @property string $session
 * @property int $occurrences
 * @property string|null $event_key Keeps an event from being told twice.
 * @property string $status
 * @property int $attempts
 * @property array<string, mixed>|null $delivery_results
 * @property Carbon|null $sent_at
 * @property string|null $whatsapp_id The number WhatsApp gave the message.
 * @property string|null $whatsapp_status What WhatsApp reported afterwards: sent, delivered, read or failed.
 * @property Carbon|null $whatsapp_at
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 */
class AttendanceAlertLog extends TenantOwnedModel
{
    protected $fillable = [
        'tenant_id', 'student_id', 'alert_type', 'alert_date', 'session',
        'occurrences', 'event_key', 'status', 'attempts', 'delivery_results', 'sent_at',
        'whatsapp_id', 'whatsapp_status', 'whatsapp_at',
    ];

    protected function casts(): array
    {
        return [
            'alert_date' => 'date',
            'delivery_results' => 'array',
            'sent_at' => 'datetime',
            'whatsapp_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
