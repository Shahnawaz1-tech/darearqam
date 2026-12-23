<?php

namespace App\Support;

use App\Models\LibraryLoan;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * The student records that are a person's own: a student's own record, or a
 * parent's linked children, in the open madrasa.
 */
class OwnStudents
{
    public function __construct(private readonly TenantContext $context) {}

    /** @return Builder<Student> */
    public function of(User $user): Builder
    {
        $tenant = $this->context->current();
        if ($tenant?->pivot?->role === Tenant::ROLE_PARENT) {
            return Student::query()->whereHas('guardians', fn (Builder $guardian) => $guardian
                ->where('user_id', $user->id)->where('tenant_id', $tenant->id));
        }

        return Student::query()->where('user_id', $user->id);
    }

    /** @return Builder<LibraryLoan> Books this person borrowed, as staff or as a student. */
    public function loans(User $user): Builder
    {
        return LibraryLoan::query()->where(fn (Builder $query) => $query->where('user_id', $user->id)
            ->orWhereIn('student_id', Student::query()->where('user_id', $user->id)->select('id')));
    }
}
