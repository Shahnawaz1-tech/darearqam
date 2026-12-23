<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who is paid and one slip per person per month. A slip holds a key while it
 * counts, so the database refuses a second one for the same month.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            // Empty for staff who do not sign in.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('job_title', 100)->nullable();
            $table->unsignedInteger('monthly_amount');
            $table->boolean('is_active')->default(true);
            $table->string('created_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });

        Schema::create('salary_slips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->constrained('salary_people')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('number', 20);
            $table->char('month', 7);
            $table->unsignedInteger('basic');
            $table->unsignedInteger('additions')->default(0);
            $table->string('additions_note', 255)->nullable();
            $table->unsignedInteger('deductions')->default(0);
            $table->string('deductions_note', 255)->nullable();
            $table->unsignedInteger('net');
            $table->string('status', 10)->default('draft');
            $table->string('active_key', 20)->nullable();
            $table->foreignId('fund_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('paid_on')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('created_by_name')->nullable();
            $table->string('paid_by_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'person_id', 'active_key'], 'salary_slips_one_per_month');
            $table->index(['tenant_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_slips');
        Schema::dropIfExists('salary_people');
    }
};
