<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('madrasa_rule_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->unsignedInteger('version_number');
            $table->string('status', 20)->default('draft');
            $table->date('effective_date')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'version_number']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('madrasa_rule_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('madrasa_rule_version_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('rule_number');
            $table->string('title', 255)->nullable();
            $table->longText('content_ur');
            $table->longText('content_en')->nullable();
            $table->longText('content_ar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['madrasa_rule_version_id', 'rule_number'], 'madrasa_rule_item_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('madrasa_rule_items');
        Schema::dropIfExists('madrasa_rule_versions');
    }
};
