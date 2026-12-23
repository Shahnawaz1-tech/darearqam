<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentGuardian extends TenantOwnedModel
{
    protected $fillable = [
        'student_id', 'user_id', 'name', 'relationship', 'phone', 'email',
        'address', 'is_primary', 'can_receive_fee_alerts', 'can_receive_attendance_alerts', 'whatsapp_number',
        'cnic', 'occupation', 'emergency_contact',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'can_receive_fee_alerts' => 'boolean',
            'can_receive_attendance_alerts' => 'boolean',
        ];
    }

    /**
     * Guardians who can open the parent portal: linked to an account that is a
     * parent in this madrasa.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithAccount(Builder $query): void
    {
        $query->whereExists(fn ($member) => $member->from('tenant_user')
            ->whereColumn('tenant_user.user_id', 'student_guardians.user_id')
            ->whereColumn('tenant_user.tenant_id', 'student_guardians.tenant_id')
            ->where('tenant_user.role', Tenant::ROLE_PARENT));
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
