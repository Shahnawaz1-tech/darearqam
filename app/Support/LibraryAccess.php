<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\LibraryLibrarian;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Who may work in the library: owner, admin, branch admin, and staff named as
 * librarians. Anyone given a branch works with that branch's books only.
 */
class LibraryAccess
{
    public function __construct(private readonly StudentAccess $access) {}

    public function canWork(User $user): bool
    {
        if ($user->isMadrasaAdmin()) {
            return true;
        }

        return $this->limit($user) !== 0
            && ($user->isBranchAdmin() || LibraryLibrarian::query()->where('user_id', $user->id)->exists());
    }

    /** Naming librarians is for owners and admins, and a branch admin for their branch. */
    public function canName(User $user): bool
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
     * @param  Builder<TModel>  $query  Of rows with a branch_id.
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

    public function authorize(User $user): void
    {
        abort_unless($this->canWork($user), 403);
    }

    public function authorizeBranch(User $user, ?int $branchId): void
    {
        abort_unless($this->canWork($user) && $this->reaches($user, $branchId), 403);
    }

    /** @return Collection<int, Branch> Branches this person may pick. Empty when there is nothing to choose. */
    public function branches(User $user): Collection
    {
        return $this->limit($user) === null
            ? Branch::query()->orderBy('name')->get(['id', 'name'])
            : new Collection;
    }
}
