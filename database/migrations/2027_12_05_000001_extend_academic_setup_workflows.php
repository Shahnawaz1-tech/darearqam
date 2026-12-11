<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->string('hijri_label', 30)->nullable();
            $table->date('admissions_open_at')->nullable();
            $table->date('admissions_close_at')->nullable();
            $table->text('description')->nullable();
        });

        Schema::table('classes', function (Blueprint $table): void {
            $table->string('code', 30)->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->unique(['tenant_id', 'academic_session_id', 'code'], 'classes_session_code_unique');
        });

        Schema::table('student_sections', function (Blueprint $table): void {
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('room_number', 60)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->text('description')->nullable();
        });

        Schema::table('subjects', function (Blueprint $table): void {
            $table->string('category', 80)->nullable();
            $table->unsignedTinyInteger('weekly_periods')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->dropColumn(['category', 'weekly_periods']);
        });

        Schema::table('student_sections', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('teacher_id');
            $table->dropColumn(['room_number', 'capacity', 'description']);
        });

        Schema::table('classes', function (Blueprint $table): void {
            $table->dropUnique('classes_session_code_unique');
            $table->dropColumn(['code', 'description', 'capacity']);
        });

        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->dropColumn(['hijri_label', 'admissions_open_at', 'admissions_close_at', 'description']);
        });
    }
};
