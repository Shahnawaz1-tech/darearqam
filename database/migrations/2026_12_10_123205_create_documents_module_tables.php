<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('student_id_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('card_number', 50);
            $table->string('layout', 20)->default('portrait');
            $table->string('color', 20)->default('purple');
            $table->boolean('is_active')->default(true);
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'student_id']);
            $table->unique(['tenant_id', 'card_number']);
        });

        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 30);
            $table->text('content')->nullable();
            $table->string('locale', 10)->default('en');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'type', 'locale']);
        });

        Schema::create('student_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('certificate_templates')->nullOnDelete();
            $table->string('certificate_number', 50);
            $table->string('type', 30);
            $table->string('title', 150);
            $table->longText('content');
            $table->json('data')->nullable();
            $table->string('verification_token', 64)->unique();
            $table->date('issue_date');
            $table->string('principal_name', 150)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'certificate_number']);
            $table->index(['tenant_id', 'student_id', 'type']);
        });

        Schema::create('document_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('primary_color', 20)->default('#4a1259');
            $table->string('accent_color', 20)->default('#8b3a9c');
            $table->string('signature_name', 150)->nullable();
            $table->string('signature_title', 150)->nullable();
            $table->string('stamp_path', 255)->nullable();
            $table->json('certificate_templates')->nullable();
            $table->timestamps();
            $table->unique('tenant_id');
        });

        Schema::create('certificate_verification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('certificate_id')->constrained('student_certificates')->cascadeOnDelete();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['certificate_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('certificate_verification_logs');
        Schema::dropIfExists('document_settings');
        Schema::dropIfExists('student_certificates');
        Schema::dropIfExists('certificate_templates');
        Schema::dropIfExists('student_id_cards');
    }
};
