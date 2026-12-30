<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hostel_prayer_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('hostel_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('day');
            $table->string('prayer', 12);
            $table->string('status', 12);
            $table->string('recorded_by_name');
            $table->timestamps();
            $table->unique(['tenant_id', 'student_id', 'day', 'prayer'], 'hostel_prayer_student_day_unique');
            $table->index(['tenant_id', 'hostel_id', 'day', 'prayer'], 'hostel_prayer_day_index');
        });

        Schema::create('hostel_prayer_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('attendance_id')->constrained('hostel_prayer_attendances')->restrictOnDelete();
            $table->string('old_status', 12);
            $table->string('changed_by_name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hostel_prayer_changes');
        Schema::dropIfExists('hostel_prayer_attendances');
    }
};
