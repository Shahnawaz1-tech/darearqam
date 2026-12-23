<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Madrasas that already exist stay active, with no end date and no student
     * limit. Only new applications start as "pending".
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 500)->nullable();
            // Null means no limit.
            $table->unsignedInteger('student_limit')->nullable();
            // For information only. The system does not collect this money.
            $table->decimal('monthly_price', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('status', 20)->default('active')->index();
            $table->string('status_reason', 500)->nullable();
            $table->string('city', 100)->nullable();
            $table->foreignId('applied_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->boolean('is_trial')->default(false);
            $table->date('access_ends_on')->nullable()->index();
            // Overrides the plan for one madrasa. Null means "use the plan".
            $table->unsignedInteger('student_limit_override')->nullable();
            $table->timestamp('setup_dismissed_at')->nullable();
        });

        Schema::table('tenant_user', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
        });

        // Which madrasa did it, so one madrasa never reads another's reasons.
        Schema::table('user_approval_logs', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('platform_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->string('note', 500)->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'created_at']);
        });

        // The column came with an earlier migration, but nothing filled it.
        foreach (DB::table('tenants')->whereNull('slug')->orderBy('id')->get(['id', 'name']) as $tenant) {
            $base = mb_substr(Str::slug($tenant->name), 0, 60) ?: 'madrasa';
            $taken = DB::table('tenants')->where('slug', $base)->exists();
            DB::table('tenants')->where('id', $tenant->id)->update(['slug' => $taken ? "{$base}-{$tenant->id}" : $base]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');

        Schema::table('user_approval_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tenant_id');
        });

        Schema::table('tenant_user', function (Blueprint $table): void {
            $table->dropColumn(['suspended_at', 'suspension_reason']);
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('applied_by_id');
            $table->dropConstrainedForeignId('plan_id');
            $table->dropIndex(['status']);
            $table->dropIndex(['access_ends_on']);
            $table->dropColumn([
                'status', 'status_reason', 'city', 'approved_at', 'is_trial',
                'access_ends_on', 'student_limit_override', 'setup_dismissed_at',
            ]);
        });

        Schema::dropIfExists('plans');
    }
};
