<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('content');
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('homepage_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->json('title');
            $table->json('summary')->nullable();
            $table->json('body')->nullable();
            $table->string('category', 100)->nullable();
            $table->string('image_path')->nullable();
            $table->string('file_path')->nullable();
            $table->string('url', 500)->nullable();
            $table->json('meta')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_published')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'type', 'is_published', 'sort']);
        });

        Schema::table('notices', function (Blueprint $table): void {
            $table->json('translations')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_featured')->default(false);
        });

        // News and events are new kinds of notice, which the old enum would reject.
        Schema::table('notices', function (Blueprint $table): void {
            $table->string('type', 40)->default('general')->change();
        });

        Schema::table('gallery_images', function (Blueprint $table): void {
            $table->json('translations')->nullable();
        });

        // The gallery started with three fixed categories; the website needs more.
        Schema::table('gallery_images', function (Blueprint $table): void {
            $table->string('category', 40)->change();
        });

        Schema::table('contact_inquiries', function (Blueprint $table): void {
            $table->string('email')->nullable();
            $table->string('topic', 150)->change();
        });
    }

    public function down(): void
    {
        // gallery_images.category, notices.type and contact_inquiries.topic stay widened:
        // narrowing them again could reject rows saved since the upgrade.
        Schema::table('contact_inquiries', fn (Blueprint $table) => $table->dropColumn('email'));
        Schema::table('gallery_images', fn (Blueprint $table) => $table->dropColumn('translations'));
        Schema::table('notices', fn (Blueprint $table) => $table->dropColumn(['translations', 'image_path', 'is_featured']));
        Schema::dropIfExists('homepage_entries');
        Schema::dropIfExists('homepage_settings');
    }
};
