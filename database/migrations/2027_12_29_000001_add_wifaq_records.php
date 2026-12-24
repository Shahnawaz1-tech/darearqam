<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Wifaq ul Madaris: who is admitted to which exam, their roll numbers and results. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            // رقم التسجیل: Wifaq gives it once and it stays with the student.
            $table->string('wifaq_registration_number', 40)->nullable();
            $table->unique(['tenant_id', 'wifaq_registration_number'], 'students_wifaq_registration_unique');
        });

        Schema::create('wifaq_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            // The Hijri year of the exam, such as 1448.
            $table->unsignedSmallInteger('year');
            $table->string('level', 30);
            // Wifaq gives a new one for every exam.
            $table->string('roll_number', 30)->nullable();
            // What Wifaq announced. Nothing here is worked out by the app.
            $table->string('outcome', 15)->nullable();
            $table->unsignedSmallInteger('marks_obtained')->nullable();
            $table->unsignedSmallInteger('marks_total')->nullable();
            $table->string('grade', 60)->nullable();
            // Families and the website see the result only while this is set.
            $table->timestamp('published_at')->nullable();
            $table->string('added_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'student_id', 'year', 'level'], 'wifaq_entries_student_unique');
            $table->index(['tenant_id', 'year', 'level', 'roll_number'], 'wifaq_entries_roll_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wifaq_entries');

        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique('students_wifaq_registration_unique');
            $table->dropColumn('wifaq_registration_number');
        });
    }
};
