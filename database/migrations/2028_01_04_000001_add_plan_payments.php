<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What madrasas pay the platform owner, written down by hand. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->date('paid_on')->index();
            $table->string('method', 10);
            $table->string('reference', 100)->nullable();
            $table->string('note', 500)->nullable();
            // One form is one payment, however often it is sent.
            $table->uuid('request_key');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recorded_by_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_payments');
    }
};
