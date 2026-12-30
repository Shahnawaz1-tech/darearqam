<?php

namespace App\Models;

class HostelPrayerChange extends TenantOwnedModel
{
    protected $fillable = ['attendance_id', 'old_status', 'changed_by_name'];
}
