<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_test_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_id');
            $table->string('recipient', 20);
            $table->string('template', 512);
            $table->text('body');
            $table->string('status', 20);
            $table->string('provider_reference', 191)->nullable();
            $table->string('detail', 500)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_test_messages');
    }
};
