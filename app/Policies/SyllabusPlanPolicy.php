<?php

namespace App\Policies;

use App\Models\Syllabus;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;

/**
 * Who may write syllabi. A branch admin writes those of the branch and only
 * reads the ones shared by the whole madrasa. Teachers reach a syllabus
 * through their classes (App\Services\Syllabus\Tracks), not from here.
 */
class SyllabusPlanPolicy
{
    public function __construct(private readonly StudentAccess $access, private readonly TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return $user->isMadrasaAdmin() || $this->access->authorizedBranchId($user) !== null && $user->isBranchAdmin();
    }

    public function view(User $user, Syllabus $syllabus): bool
    {
        return $this->isOurs($syllabus) && ($user->isMadrasaAdmin()
            || ($this->viewAny($user) && ($syllabus->branch_id === null || $syllabus->branch_id === $this->access->authorizedBranchId($user))));
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Syllabus $syllabus): bool
    {
        return $this->view($user, $syllabus) && ($user->isMadrasaAdmin() || $syllabus->branch_id !== null);
    }

    public function delete(User $user, Syllabus $syllabus): bool
    {
        return $this->update($user, $syllabus);
    }

    private function isOurs(Syllabus $syllabus): bool
    {
        return (int) $syllabus->tenant_id === (int) $this->context->current()?->getKey();
    }
}
