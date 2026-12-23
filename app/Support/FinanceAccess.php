<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Who may work with money that does not belong to one student: expenses,
 * salaries, donations and the cash book. Student fees use StudentPolicy.
 *
 * Recording: owner, admin, accountant and branch admin. Approving (concessions,
 * cancellations, reversals, pay): owner, admin and branch admin. Anyone given a
 * branch works in that branch only.
 */
class FinanceAccess
{
    public function __construct(private readonly StudentAccess $access) {}

    public function canRecord(User $user): bool
    {
        return $user->isMadrasaAdmin()
            || (($user->isBranchAdmin() || $user->isTenantAccountant()) && $this->limit($user) !== 0);
    }

    public function canApprove(User $user): bool
    {
        return $user->isMadrasaAdmin() || ($user->isBranchAdmin() && $this->limit($user) !== 0);
    }

    /** The branch this person is limited to. Null is the whole madrasa, 0 is nothing. */
    public function limit(User $user): ?int
    {
        return $this->access->branchLimit($user);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scope(Builder $query, User $user): Builder
    {
        $limit = $this->limit($user);

        return $limit === null ? $query : $query->where($query->qualifyColumn('branch_id'), $limit);
    }

    public function reaches(User $user, ?int $branchId): bool
    {
        $limit = $this->limit($user);

        return $limit === null || ($limit !== 0 && $limit === $branchId);
    }

    /** The branch a new record belongs to. A person limited to a branch cannot choose another. */
    public function branchFor(User $user, ?int $chosen): ?int
    {
        return $this->limit($user) ?? $chosen;
    }

    /** @return Collection<int, Branch> Branches this person may pick. Empty when there is nothing to choose. */
    public function branches(User $user): Collection
    {
        return $this->limit($user) === null
            ? Branch::query()->orderBy('name')->get(['id', 'name'])
            : new Collection;
    }

    public function authorizeRecord(User $user, ?int $branchId = null, bool $existing = false): void
    {
        abort_unless($this->canRecord($user) && (! $existing || $this->reaches($user, $branchId)), 403);
    }

    public function authorizeApprove(User $user, ?int $branchId): void
    {
        abort_unless($this->canApprove($user) && $this->reaches($user, $branchId), 403);
    }
}
