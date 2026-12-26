<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Invoices to madrasas, checking of the payments they send, refunds, and where they pay. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('amount');
            $table->date('issued_on');
            $table->date('due_on')->index();
            $table->string('note', 500)->nullable();
            // One form is one invoice, however often it is sent.
            $table->uuid('request_key');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'issued_on']);
        });

        Schema::table('plan_payments', function (Blueprint $table): void {
            $table->foreignId('invoice_id')->nullable()->constrained('plan_invoices')->restrictOnDelete();
            // Every payment until now was written down by the platform itself.
            $table->string('state', 10)->default('verified')->index();
            $table->boolean('from_madrasa')->default(false);
            $table->timestamp('checked_at')->nullable();
            $table->string('checked_by_name')->nullable();
            $table->string('refuse_reason', 255)->nullable();
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            // The sum of its refunds, kept with it so that totals stay simple.
            $table->unsignedInteger('refunded')->default(0);
        });

        Schema::create('plan_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_payment_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->date('refunded_on');
            $table->string('method', 10);
            $table->string('reference', 100)->nullable();
            $table->string('reason', 255);
            $table->uuid('request_key');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recorded_by_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['plan_payment_id', 'request_key']);
        });

        Schema::create('platform_accounts', function (Blueprint $table): void {
            $table->id();
            // A bank, or a wallet such as JazzCash.
            $table->string('name', 100);
            $table->string('account_title', 100);
            $table->string('account_number', 40)->nullable();
            $table->string('iban', 34)->nullable();
            $table->string('updated_by_name')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Without these columns a payment that was refused, still waits or was paid
     * back would count as received money, so it stops while anything is in use.
     */
    public function down(): void
    {
        $used = DB::table('plan_payments')->where('state', '!=', 'verified')->orWhere('from_madrasa', true)->exists()
            || DB::table('plan_refunds')->exists() || DB::table('plan_invoices')->exists() || DB::table('platform_accounts')->exists();
        if ($used) {
            throw new RuntimeException('There are invoices, refunds, payment accounts or payments sent by madrasas. Undoing this migration would lose them.');
        }

        Schema::dropIfExists('platform_accounts');
        Schema::dropIfExists('plan_refunds');

        Schema::table('plan_payments', function (Blueprint $table): void {
            $table->dropForeign(['invoice_id']);
            $table->dropIndex(['state']);
        });
        Schema::table('plan_payments', function (Blueprint $table): void {
            $table->dropColumn([
                'invoice_id', 'state', 'from_madrasa', 'checked_at', 'checked_by_name', 'refuse_reason',
                'proof_path', 'proof_name', 'refunded',
            ]);
        });

        Schema::dropIfExists('plan_invoices');
    }
};
