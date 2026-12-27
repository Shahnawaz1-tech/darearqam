<?php

namespace App\Policies;

use App\Models\Homework;
use App\Models\User;
use App\Support\ClassAccess;
use App\Tenancy\TenantContext;

/**
 * Whoever may work in the class or section may read and check its homework. A
 * teacher changes and deletes only what they set; the office may correct any.
 */
class HomeworkPolicy
{
    public function __construct(private readonly ClassAccess $classes) {}

    public function view(User $user, Homework $homework): bool
    {
        return $homework->tenant_id === app(TenantContext::class)->current()?->getKey()
            && $this->classes->scopeWork(Homework::query()->whereKey($homework->id), $user)->exists();
    }

    public function check(User $user, Homework $homework): bool
    {
        return $this->view($user, $homework);
    }

    public function update(User $user, Homework $homework): bool
    {
        return $this->view($user, $homework)
            && (! $this->classes->isTeacher($user) || $homework->isBy($user));
    }

    public function delete(User $user, Homework $homework): bool
    {
        return $this->update($user, $homework);
    }
}
