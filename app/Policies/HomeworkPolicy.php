<?php

namespace App\Policies;

use App\Models\Homework;
use App\Models\User;
use App\Support\ClassAccess;
use App\Tenancy\TenantContext;

/** Whoever may work in the class may set and check its homework. */
class HomeworkPolicy
{
    public function __construct(private readonly ClassAccess $classes) {}

    public function view(User $user, Homework $homework): bool
    {
        return $homework->tenant_id === app(TenantContext::class)->current()?->getKey()
            && $this->classes->allows($user, $homework->class_id);
    }

    public function update(User $user, Homework $homework): bool
    {
        return $this->view($user, $homework);
    }

    public function delete(User $user, Homework $homework): bool
    {
        return $this->view($user, $homework);
    }
}
