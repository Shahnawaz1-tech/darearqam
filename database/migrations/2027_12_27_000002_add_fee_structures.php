<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What is charged: fees by class and branch, a concession per student, and the
 * lines a challan is made of. A line holds a key, so the database refuses to
 * charge the same fee to a student twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_structures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // Empty means every branch, or every class.
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('frequency', 10);
            $table->unsignedInteger('amount');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            // For an admission fee: only students admitted from the start date.
            $table->boolean('new_students_only')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('student_fee_concessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('kind', 10);
            $table->unsignedInteger('value')->default(0);
            $table->string('applies_to', 10)->default('monthly');
            $table->string('reason', 255);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approved_by_name')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_by_name')->nullable();
            $table->string('end_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'student_id']);
        });

        Schema::create('student_fee_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('student_fee_invoices')->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_structure_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedInteger('amount');
            // Emptied when the bill is cancelled, so the fee can be charged again.
            $table->string('charge_key', 60)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'student_id', 'charge_key'], 'fee_items_one_per_charge');
            $table->index(['tenant_id', 'invoice_id']);
        });

        Schema::table('student_fee_discounts', function (Blueprint $table): void {
            $table->foreignId('concession_id')->nullable()->constrained('student_fee_concessions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_fee_discounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('concession_id'));
        Schema::dropIfExists('student_fee_invoice_items');
        Schema::dropIfExists('student_fee_concessions');
        Schema::dropIfExists('fee_structures');
    }
};
