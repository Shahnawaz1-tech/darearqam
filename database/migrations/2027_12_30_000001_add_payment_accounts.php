<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where parents pay fees to: the madrasa's account, and a branch's own where it has one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // Saving an account writes the branch into the finance history, so
            // such a branch counts as used and the screen will not delete it.
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            // The branch, or 0 for the whole madrasa, so each has one account at most.
            $table->unsignedBigInteger('branch_key')->default(0);
            $table->string('bank_name', 100)->nullable();
            $table->string('account_title', 100);
            $table->string('account_number', 40)->nullable();
            $table->string('iban', 34)->nullable();
            $table->string('raast_id', 40)->nullable();
            $table->string('qr_path')->nullable();
            $table->string('updated_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'branch_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_accounts');
    }
};
