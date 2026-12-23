<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Hostel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who may work in Darul Iqama.
 *
 * Managing (hostels, rooms, wardens, who moves in and out): owner and admin
 * everywhere, a branch admin in their branch. Who lives in a hostel changes the
 * monthly bill, so a warden does not decide it.
 *
 * Daily work (roll call, moving between rooms): the above, and the warden of
 * that hostel.
 */
class HostelAccess
{
    public function __construct(private readonly StudentAccess $access) {}

    public function canManage(User $user): bool
    {
        return $user->isMadrasaAdmin() || ($user->isBranchAdmin() && $this->limit($user) !== 0);
    }

    public function canOpenAny(User $user): bool
    {
        return $this->canManage($user) || Hostel::query()->where('warden_id', $user->id)->exists();
    }

    /** The branch a manager is limited to. Null is the whole madrasa. */
    public function limit(User $user): ?int
    {
        return $this->access->branchLimit($user);
    }

    /** @return Builder<Hostel> The hostels this person may open. */
    public function hostels(User $user): Builder
    {
        $managed = $this->canManage($user);
        $limit = $managed ? $this->limit($user) : null;

        return Hostel::query()->where(function (Builder $query) use ($user, $managed, $limit): void {
            $query->where('warden_id', $user->id);
            if ($managed) {
                $limit === null ? $query->orWhereNotNull('id') : $query->orWhere('branch_id', $limit);
            }
        });
    }

    public function manages(User $user, Hostel $hostel): bool
    {
        if (! $this->canManage($user)) {
            return false;
        }
        $limit = $this->limit($user);

        return $limit === null || $limit === $hostel->branch_id;
    }

    public function authorizeManage(User $user, ?Hostel $hostel = null): void
    {
        abort_unless($hostel === null ? $this->canManage($user) : $this->manages($user, $hostel), 403);
    }

    public function authorizeOpen(User $user, Hostel $hostel): void
    {
        abort_unless($hostel->warden_id === $user->id || $this->manages($user, $hostel), 403);
    }

    /** @return Collection<int, Branch> Branches a manager may pick. Empty when there is nothing to choose. */
    public function branches(User $user): Collection
    {
        return $this->canManage($user) && $this->limit($user) === null
            ? Branch::query()->orderBy('name')->get(['id', 'name'])
            : new Collection;
    }
}
