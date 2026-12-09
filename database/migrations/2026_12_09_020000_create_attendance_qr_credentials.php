<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_qr_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->boolean('is_active')->default(true);
            $table->timestamp('issued_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'subject_type', 'subject_id'], 'attendance_qr_subject_unique');
            $table->index(['tenant_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_qr_credentials');
    }
};
