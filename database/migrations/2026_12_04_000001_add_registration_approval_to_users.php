<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('registration_status', 20)->default('approved')->index();
            $table->string('registration_role', 20)->nullable();
            $table->foreignId('registration_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->index(['registration_tenant_id', 'registration_status']);
        });

        Schema::create('user_approval_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_approval_logs');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['registration_tenant_id', 'registration_status']);
            $table->dropForeign(['registration_tenant_id']);
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['rejected_by']);
            $table->dropIndex(['registration_status']);
            $table->dropColumn([
                'registration_status', 'registration_role', 'registration_tenant_id',
                'approved_by', 'approved_at', 'rejected_by', 'rejected_at',
                'rejection_reason', 'suspension_reason',
            ]);
        });
    }
};
