<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Payment gateways of the platform owner, and every attempt to pay an invoice with one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateways', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 20)->unique();
            // Off: the gateway's test system, where no real money moves.
            $table->boolean('live')->default(false);
            $table->boolean('enabled')->default(false);
            // Encrypted with the key of the application.
            $table->text('credentials')->nullable();
            $table->timestamp('keys_saved_at')->nullable();
            // A test payment came through with exactly these keys.
            $table->timestamp('tested_at')->nullable();
            $table->string('updated_by_name')->nullable();
            $table->timestamps();
        });

        Schema::create('plan_checkouts', function (Blueprint $table): void {
            $table->id();
            // Both empty for a test payment of the platform owner.
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('plan_invoices')->restrictOnDelete();
            $table->string('gateway', 20);
            $table->boolean('live');
            // Our own number for it, which the gateway gives back. JazzCash takes 20 characters at most.
            $table->string('reference', 20)->unique();
            $table->string('gateway_reference', 100)->nullable();
            $table->unsignedInteger('amount');
            $table->string('state', 10)->default('open');
            $table->string('problem', 255)->nullable();
            // One attempt is one payment, however often the gateway tells about it.
            $table->foreignId('plan_payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('started_by_name')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'gateway_reference']);
            $table->index(['state', 'checked_at']);
        });
    }

    /** The attempts prove where online payments came from, so they are not thrown away. */
    public function down(): void
    {
        if (DB::table('plan_checkouts')->exists() || DB::table('payment_gateways')->exists()) {
            throw new RuntimeException('There are saved gateways or online payments. Undoing this migration would lose them.');
        }

        Schema::dropIfExists('plan_checkouts');
        Schema::dropIfExists('payment_gateways');
    }
};
