<?php

namespace App\Models;

use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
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
        $query->whereIn('student_guardians.user_id', app(MadrasaDatabases::class)->values(
            PlatformDatabase::table('tenant_user')
                // An unknown madrasa has no members.
                ->where('tenant_user.tenant_id', app(TenantContext::class)->current()?->getKey() ?? 0)
                ->where('tenant_user.role', Tenant::ROLE_PARENT),
            'tenant_user.user_id',
        ));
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
