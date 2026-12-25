<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Miqdar-e-Khawandagi: the detailed syllabus, which class follows it, what was
 * taught each day and what is planned next. Only new tables and one nullable
 * column, so the term targets for exam papers and every other record stay as
 * they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('syllabus_settings')->nullable();
        });

        Schema::create('syllabus_programs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // The built-in program it works like: which kinds of teaching it has.
            $table->string('behaves_like', 20);
            $table->string('measure', 20);
            $table->string('unit_label', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'name'], 'syllabus_programs_name_unique');
        });

        Schema::create('syllabi', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            // Without a branch it is for the whole madrasa.
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            // A template has no session.
            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('admission_departments')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('program', 20);
            $table->foreignId('program_id')->nullable()->constrained('syllabus_programs')->nullOnDelete();
            $table->boolean('is_template')->default(false);
            $table->string('status', 20)->default('draft');
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'status'], 'syllabi_status_idx');
        });

        Schema::create('syllabus_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('syllabus_id')->constrained('syllabi')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 20)->default('draft');
            $table->date('starts_on')->nullable();
            $table->date('target_on')->nullable();
            // Off: teaching something again adds nothing to the coverage.
            $table->boolean('revision_counts')->default(false);
            $table->string('change_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['syllabus_id', 'number'], 'syllabus_versions_number_unique');
        });

        Schema::create('syllabus_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('syllabus_versions')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('syllabus_items')->cascadeOnDelete();
            // The same topic in every version, so its teaching still counts after a revision.
            $table->uuid('lineage');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->text('objectives')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('measure', 20);
            $table->string('unit_label', 40)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            // The number of its first page, ayat or lesson: pages 21 to 40 begin at 21.
            $table->unsignedInteger('first_unit')->default(1);
            $table->date('planned_from')->nullable();
            $table->date('planned_to')->nullable();
            $table->unsignedSmallInteger('periods')->nullable();
            $table->foreignId('prerequisite_id')->nullable()->constrained('syllabus_items')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['version_id', 'lineage'], 'syllabus_items_lineage_unique');
            $table->index(['version_id', 'position'], 'syllabus_items_order_idx');
        });

        Schema::create('syllabus_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('syllabus_id')->constrained('syllabi')->cascadeOnDelete();
            // The version the class follows. Empty until the first one is published.
            $table->foreignId('version_id')->nullable()->constrained('syllabus_versions')->nullOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            // Only for this section; without one it is for the class.
            $table->foreignId('section_id')->nullable()->constrained('student_sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            // One syllabus, but each section has its own progress.
            $table->boolean('by_section')->default(false);
            $table->date('starts_on')->nullable();
            $table->date('target_on')->nullable();
            $table->string('status', 20)->default('active');
            $table->date('ended_on')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            // One open syllabus for a class (or section) and subject. Empty once ended.
            $table->string('live_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'live_key'], 'syllabus_assignments_live_unique');
            $table->index(['tenant_id', 'class_id', 'status'], 'syllabus_assignments_class_idx');
            $table->index(['tenant_id', 'subject_id', 'status'], 'syllabus_assignments_subject_idx');
        });

        Schema::create('teaching_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignment_id')->constrained('syllabus_assignments')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('student_sections')->cascadeOnDelete();
            // The version and topic as they were on that day.
            $table->foreignId('version_id')->constrained('syllabus_versions')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('syllabus_items')->cascadeOnDelete();
            $table->uuid('lineage');
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('taught_on');
            $table->string('kind', 20);
            // Whether it adds to the coverage, as the syllabus said on that day.
            $table->boolean('counts')->default(true);
            // How much of the topic was done before and after this lesson.
            $table->decimal('from_quantity', 10, 2);
            $table->decimal('to_quantity', 10, 2);
            $table->decimal('quantity', 10, 2);
            $table->unsignedSmallInteger('periods')->nullable();
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('reference', 150)->nullable();
            $table->string('quality', 20)->nullable();
            $table->string('remarks', 1000)->nullable();
            $table->uuid('request_key')->nullable();
            // One entry a day for a teacher, topic and kind. Empty once cancelled.
            $table->string('live_key', 150)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key'], 'teaching_entries_request_unique');
            $table->unique(['tenant_id', 'live_key'], 'teaching_entries_live_unique');
            $table->index(['tenant_id', 'assignment_id', 'section_id', 'lineage'], 'teaching_entries_topic_idx');
            $table->index(['tenant_id', 'taught_on'], 'teaching_entries_day_idx');
            $table->index(['tenant_id', 'teacher_id', 'taught_on'], 'teaching_entries_teacher_idx');
        });

        Schema::create('lesson_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignment_id')->constrained('syllabus_assignments')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('student_sections')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('syllabus_items')->cascadeOnDelete();
            $table->uuid('lineage');
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('planned_on');
            // The first day it was planned for, once it has been moved.
            $table->date('first_planned_on')->nullable();
            $table->decimal('quantity', 10, 2)->nullable();
            $table->unsignedSmallInteger('periods')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('planned');
            $table->foreignId('entry_id')->nullable()->constrained('teaching_entries')->nullOnDelete();
            $table->string('missed_reason', 20)->nullable();
            $table->string('missed_note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // One plan a day for a class and topic. Empty once missed.
            $table->string('live_key', 150)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'live_key'], 'lesson_plans_live_unique');
            $table->index(['tenant_id', 'planned_on', 'status'], 'lesson_plans_day_idx');
        });

        Schema::create('teaching_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'starts_on'], 'teaching_holidays_date_idx');
        });

        Schema::create('syllabus_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('record_type', 20);
            $table->unsignedBigInteger('record_id');
            $table->foreignId('syllabus_id')->nullable()->constrained('syllabi')->nullOnDelete();
            $table->string('action', 40);
            $table->string('title', 200);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'record_type', 'record_id'], 'syllabus_audits_record_idx');
            $table->index(['tenant_id', 'created_at'], 'syllabus_audits_recent_idx');
        });

        Schema::create('syllabus_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            // What it is about and when, so nobody is told the same thing twice.
            $table->string('alert_key', 120);
            $table->string('title', 200);
            $table->string('message', 500);
            $table->string('action_url', 255);
            // Beside the notification: whatsapp or sms, and what the provider answered.
            $table->string('channel', 20)->nullable();
            $table->string('delivery_status', 20)->nullable();
            $table->string('delivery_detail', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'alert_key'], 'syllabus_alerts_key_unique');
        });
    }

    public function down(): void
    {
        foreach (['syllabus_alerts', 'syllabus_audits', 'teaching_holidays', 'lesson_plans', 'teaching_entries',
            'syllabus_assignments', 'syllabus_items', 'syllabus_versions', 'syllabi', 'syllabus_programs'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('syllabus_settings'));
    }
};
