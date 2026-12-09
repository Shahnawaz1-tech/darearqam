<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceAlertLog extends Model
{
    protected $fillable = [
        'tenant_id', 'student_id', 'alert_type', 'alert_date', 'session',
        'occurrences', 'status', 'delivery_results',
    ];

    protected function casts(): array
    {
        return [
            'alert_date' => 'date',
            'delivery_results' => 'array',
        ];
    }
}
