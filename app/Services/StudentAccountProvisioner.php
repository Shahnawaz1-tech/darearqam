<?php

namespace App\Services;

use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
class StudentAccountProvisioner
{
    public function ensureStudentRecord(User $user, Tenant $tenant, TenantContext $context): Student
    {
        abort_unless(
            $context->current()?->is($tenant)
                && $user->tenants()->whereKey($tenant->id)->wherePivot('role', Tenant::ROLE_STUDENT)->exists(),
            403,
        );

        $student = Student::query()->where('user_id', $user->id)->first();
        if ($student !== null) {
            return $student;
        }

        // Link an existing admission record when it uses the same email.
        $student = Student::query()
            ->whereNull('user_id')
            ->where('email', $user->email)
            ->orderBy('id')
            ->first();

        if ($student !== null) {
            $student->user_id = $user->id;
            $student->save();

            return $student;
        }

        // Public registration does not collect admission details. Keep the
        // portal account usable while the school completes the admission form.
        return Student::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'name' => mb_substr($user->name, 0, 100),
            'email' => $user->email,
            'phone' => $user->phone,
            'gender' => 'other',
            'status' => 'pending_admission',
        ]);
    }
}
