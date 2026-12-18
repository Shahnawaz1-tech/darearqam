<?php

namespace App\Models\Scopes;

use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Schema;

class BranchScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     * Only applies to branch admins and staff - restricts to their authorized branch.
     */
    public function apply(Builder $builder, Model $model): void
    {
        $user = auth()->user();
        
        if ($user === null) {
            return;
        }

        // Only apply for branch-level users
        if (! ($user->isBranchAdmin() || $user->isBranchStaff())) {
            return;
        }

        $branchId = app(StudentAccess::class)->authorizedBranchId($user);
        
        if ($branchId === null) {
            // No authorized branch - restrict to empty result set
            $builder->whereRaw('1 = 0');
            return;
        }

        // Unassigned records are not visible to a branch user. A missing
        // branch assignment must never widen branch access.
        if (Schema::hasColumn($model->getTable(), 'branch_id')) {
            $builder->where($model->qualifyColumn('branch_id'), $branchId);
        }
    }
}
