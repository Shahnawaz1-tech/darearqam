<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('syllabus_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->string('term', 24);
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('from_unit', 120);
            $table->string('to_unit', 120);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'academic_year_id', 'term', 'class_id', 'subject_id'], 'syllabus_target_unique');
            $table->index(['tenant_id', 'academic_year_id', 'term', 'locked_at'], 'syllabus_target_filter_idx');
        });

        Schema::create('syllabus_coverages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('syllabus_target_id')->constrained('syllabus_targets')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->string('completed_from', 120)->nullable();
            $table->string('completed_to', 120)->nullable();
            $table->string('status', 20)->default('not_started');
            $table->text('remarks')->nullable();
            $table->foreignId('entered_by')->constrained('users')->cascadeOnDelete();
            $table->string('source', 20);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['syllabus_target_id', 'teacher_id'], 'syllabus_coverage_teacher_unique');
            $table->index(['tenant_id', 'status', 'submitted_at'], 'syllabus_coverage_filter_idx');
        });

        Schema::create('syllabus_coverage_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coverage_id')->constrained('syllabus_coverages')->cascadeOnDelete();
            $table->foreignId('changed_by')->constrained('users')->cascadeOnDelete();
            $table->json('old_values')->nullable();
            $table->json('new_values');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'coverage_id', 'created_at'], 'syllabus_coverage_log_timeline_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('syllabus_coverage_logs');
        Schema::dropIfExists('syllabus_coverages');
        Schema::dropIfExists('syllabus_targets');
    }
};
