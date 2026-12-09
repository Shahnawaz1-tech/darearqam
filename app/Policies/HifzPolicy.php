<?php

namespace App\Policies;

use App\Models\HifzLog;
use App\Models\User;
use App\Support\StudentAccess;
use Illuminate\Support\Facades\Gate;

class HifzPolicy
{
    public function view(User $user, HifzLog $log): bool
    {
        return $log->student !== null && app(StudentAccess::class)->canView($user, $log->student);
    }

    public function create(User $user, HifzLog $log): bool
    {
        return $log->student !== null && Gate::forUser($user)->allows('manageHifz', $log->student);
    }

    public function update(User $user, HifzLog $log): bool
    {
        return $this->create($user, $log);
    }
}
