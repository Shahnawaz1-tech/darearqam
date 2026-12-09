<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_access_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('device_uuid');
            $table->char('secret_hash', 64)->unique();
            $table->json('class_ids');
            $table->timestamp('expires_at');
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'device_uuid'], 'offline_device_user_unique');
            $table->index(['tenant_id', 'user_id', 'expires_at']);
        });

        Schema::create('offline_sync_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('offline_access_devices')->cascadeOnDelete();
            $table->uuid('operation_uuid');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('class_id');
            $table->date('attendance_date');
            $table->string('session', 20);
            $table->string('status', 20);
            $table->string('result', 20)->default('processing');
            $table->string('result_detail', 120)->nullable();
            $table->timestamp('client_recorded_at')->nullable();
            $table->timestamp('server_received_at');
            $table->timestamps();
            $table->unique(['device_id', 'operation_uuid'], 'offline_operation_device_uuid_unique');
            $table->index(['tenant_id', 'attendance_date', 'class_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_sync_operations');
        Schema::dropIfExists('offline_access_devices');
    }
};
