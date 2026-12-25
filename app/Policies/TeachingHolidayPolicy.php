<?php

namespace App\Policies;

use App\Models\TeachingHoliday;
use App\Models\User;
use App\Support\StudentAccess;

/** The whole madrasa's holidays belong to its admins; a branch keeps its own. */
class TeachingHolidayPolicy
{
    public function __construct(private readonly StudentAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isMadrasaAdmin() || ($user->isBranchAdmin() && $this->access->authorizedBranchId($user) !== null);
    }

    public function delete(User $user, TeachingHoliday $holiday): bool
    {
        return $user->isMadrasaAdmin()
            || ($user->isBranchAdmin() && $holiday->branch_id !== null && $holiday->branch_id === $this->access->authorizedBranchId($user));
    }
}
