<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * A branch belongs to a madrasa (tenant), and a person's branch is stored on
 * their membership, because one account can belong to several madrasas.
 *
 * Additive only. users.branch_id and branches.madrasa_id are left in place so
 * the previous code keeps working if this is undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->unsignedBigInteger('madrasa_id')->nullable()->change();
        });

        Schema::table('tenant_user', function (Blueprint $table) {
            // Restrict: deleting a branch must never silently widen someone's access.
            $table->foreignId('branch_id')->nullable()->after('role')->constrained('branches')->restrictOnDelete();
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('slug', 80)->nullable()->unique()->after('name');
        });

        $this->copyCertainBranches();
    }

    public function down(): void
    {
        Schema::table('tenant_user', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }

    /** Copy a branch only where it plainly belongs to that membership's madrasa. */
    private function copyCertainBranches(): void
    {
        $matches = DB::table('tenant_user')
            ->join('users', 'users.id', '=', 'tenant_user.user_id')
            ->join('branches', 'branches.id', '=', 'users.branch_id')
            ->whereColumn('branches.tenant_id', 'tenant_user.tenant_id')
            ->get(['tenant_user.tenant_id', 'tenant_user.user_id', 'users.branch_id']);

        foreach ($matches as $match) {
            DB::table('tenant_user')
                ->where('tenant_id', $match->tenant_id)
                ->where('user_id', $match->user_id)
                ->update(['branch_id' => $match->branch_id]);
        }

        $unmatched = DB::table('users')->whereNotNull('branch_id')
            ->whereNotIn('id', $matches->pluck('user_id')->all())
            ->count();

        if ($unmatched > 0) {
            Log::warning('branch_membership.needs_review', ['users_with_a_branch_outside_their_madrasa' => $unmatched]);
        }
    }
};
