<?php

namespace App\Models;

/**
 * @property string $old_status
 * @property string|null $old_note
 * @property string|null $changed_by_name
 */
class HostelRollCallChange extends TenantOwnedModel
{
    protected $fillable = [
        'roll_call_id', 'old_status', 'old_note', 'changed_by_name',
    ];
}
