<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What was sent to a family about its application, and what became of it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('channel', 20);
            $table->string('recipient', 150)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('body');
            // queued, sent (the provider took it), failed, skipped (it could not be tried)
            $table->string('status', 20)->default('queued');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('provider_reference', 191)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'admission_application_id', 'id'], 'admission_messages_application_idx');
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_messages');
    }
};
