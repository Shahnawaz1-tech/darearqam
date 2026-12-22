<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform-level sales enquiries. Deliberately not tenant-owned: a
        // madrasa's staff must never see another madrasa's enquiry.
        Schema::create('demo_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20)->default('demo');
            $table->string('madrasa_name', 150);
            $table->string('contact_name', 100);
            $table->string('email', 255);
            $table->string('phone', 30);
            $table->string('city', 100);
            $table->unsignedSmallInteger('branches')->default(1);
            $table->text('message')->nullable();
            $table->string('locale', 5)->default('en');
            $table->string('status', 20)->default('new');
            $table->foreignId('handled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['email', 'created_at']);
        });

        Schema::create('site_settings', function (Blueprint $table): void {
            $table->string('key', 50)->primary();
            $table->json('value');
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('demo_requests');
    }
};
