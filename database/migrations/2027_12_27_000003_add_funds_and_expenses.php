<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money is kept in named funds, so zakat never mixes with the rest, and every
 * expense names the fund it was paid from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            // What was already in hand when the madrasa started using this.
            $table->unsignedInteger('opening_cash')->default(0);
            $table->unsignedInteger('opening_bank')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'kind']);
        });

        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('fund_id')->constrained()->restrictOnDelete();
            $table->string('number', 20);
            $table->date('spent_on');
            $table->string('category', 60);
            $table->string('payee', 120)->nullable();
            $table->string('description', 255);
            $table->unsignedInteger('amount');
            $table->string('method', 10);
            $table->string('reference', 100)->nullable();
            $table->string('bill_path')->nullable();
            $table->string('bill_name')->nullable();
            $table->uuid('request_key');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recorded_by_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('funds');
    }
};
