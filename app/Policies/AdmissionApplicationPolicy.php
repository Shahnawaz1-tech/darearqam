<?php

namespace App\Policies;

use App\Models\AdmissionApplication;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentAccess;
use Illuminate\Support\Facades\Gate;

/** Whoever may admit students, limited to their own branch. */
class AdmissionApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('create', Student::class);
    }

    /** An application without a branch belongs to the owner and admins only. */
    public function view(User $user, AdmissionApplication $application): bool
    {
        $branch = app(StudentAccess::class)->branchLimit($user);

        return $this->viewAny($user) && ($branch === null || (int) $application->branch_id === $branch && $branch !== 0);
    }

    public function update(User $user, AdmissionApplication $application): bool
    {
        return $this->view($user, $application);
    }
}
