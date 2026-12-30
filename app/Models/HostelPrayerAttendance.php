<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class HostelPrayerAttendance extends TenantOwnedModel
{
    public const PRAYERS = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'];

    public const STATUSES = ['present', 'absent', 'excused'];

    protected $fillable = ['hostel_id', 'student_id', 'day', 'prayer', 'status', 'recorded_by_name'];

    /** @return HasMany<HostelPrayerChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(HostelPrayerChange::class, 'attendance_id');
    }
}
