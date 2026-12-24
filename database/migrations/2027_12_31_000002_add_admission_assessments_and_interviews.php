<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_assessment_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('name_ur', 150)->nullable();
            $table->string('name_ar', 150)->nullable();
            $table->string('category', 30);
            // Only for this department, or for every applicant.
            $table->foreignId('department_id')->nullable()->constrained('admission_departments')->nullOnDelete();
            $table->unsignedSmallInteger('total_marks');
            $table->unsignedSmallInteger('passing_marks');
            // [{name, marks}]: parts whose marks add up to the total.
            $table->json('criteria')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'is_active', 'sort_order'], 'admission_templates_active_sort_idx');
        });

        Schema::create('admission_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('admission_assessment_templates')->nullOnDelete();
            // Copied from the template, so changing it later leaves given marks as they were.
            $table->string('name', 120);
            $table->string('category', 30);
            $table->unsignedSmallInteger('total_marks');
            $table->unsignedSmallInteger('passing_marks');
            $table->json('criteria')->nullable();
            $table->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('evaluator_name')->nullable();
            // The madrasa's own day and clock, without a time zone.
            $table->date('scheduled_on');
            $table->string('scheduled_time', 5)->nullable();
            $table->string('place', 150)->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->json('scores')->nullable();
            $table->decimal('marks', 7, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'admission_application_id', 'status'], 'admission_assessments_application_idx');
            $table->index(['tenant_id', 'evaluator_id', 'status'], 'admission_assessments_evaluator_idx');
        });

        Schema::create('admission_interviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('interviewer_name')->nullable();
            $table->date('scheduled_on');
            $table->string('scheduled_time', 5)->nullable();
            $table->string('place', 150)->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->boolean('student_attended')->nullable();
            $table->boolean('parent_attended')->nullable();
            $table->string('recommendation', 20)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'admission_application_id', 'status'], 'admission_interviews_application_idx');
            $table->index(['tenant_id', 'interviewer_id', 'status'], 'admission_interviews_interviewer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_interviews');
        Schema::dropIfExists('admission_assessments');
        Schema::dropIfExists('admission_assessment_templates');
    }
};
