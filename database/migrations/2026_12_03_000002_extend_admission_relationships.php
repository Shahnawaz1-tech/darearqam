<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            if (! Schema::hasColumn('students', 'previous_session')) {
                $table->string('previous_session', 30)->nullable();
            }
            if (! Schema::hasColumn('students', 'previous_registration_number')) {
                $table->string('previous_registration_number', 40)->nullable();
            }
            if (! Schema::hasColumn('students', 'date_of_leaving')) {
                $table->date('date_of_leaving')->nullable();
            }
            if (! Schema::hasColumn('students', 'leaving_reason')) {
                $table->string('leaving_reason', 255)->nullable();
            }
        });

        Schema::create('student_subject', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'student_id', 'subject_id'], 'student_subject_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_subject');

        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn([
                'previous_session',
                'previous_registration_number',
                'date_of_leaving',
                'leaving_reason',
            ]);
        });
    }
};
