<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zakat, sadaqat and other gifts, each into its own fund with a receipt. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('fund_id')->constrained()->restrictOnDelete();
            $table->string('number', 20);
            $table->date('received_on');
            // Empty when the giver does not wish to be named.
            $table->string('donor_name', 120)->nullable();
            $table->string('donor_phone', 32)->nullable();
            $table->unsignedInteger('amount');
            $table->string('method', 10);
            $table->string('reference', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->uuid('request_key');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recorded_by_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'received_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};
