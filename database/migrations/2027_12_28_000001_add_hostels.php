<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Darul Iqama: hostels, rooms, who lives where, the night roll call, and fees for residents. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hostels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            // male or female: who may live here.
            $table->string('gender', 10);
            $table->foreignId('warden_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('hostel_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('hostel_id')->constrained()->restrictOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('beds');
            $table->timestamps();
            $table->unique(['hostel_id', 'name']);
        });

        Schema::create('hostel_residencies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('hostel_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->constrained('hostel_rooms')->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('joined_on');
            $table->date('left_on')->nullable();
            $table->string('left_reason', 255)->nullable();
            // The student while they live there, empty afterwards: one room at a time.
            $table->unsignedBigInteger('current_key')->nullable();
            $table->string('recorded_by_name')->nullable();
            $table->string('ended_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'current_key']);
            $table->index(['tenant_id', 'hostel_id', 'left_on']);
            $table->index(['tenant_id', 'student_id']);
        });

        Schema::create('hostel_roll_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('hostel_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('night');
            $table->string('status', 10);
            $table->string('note', 255)->nullable();
            $table->string('recorded_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'student_id', 'night']);
            $table->index(['tenant_id', 'hostel_id', 'night']);
        });

        // What a roll call said before it was corrected.
        Schema::create('hostel_roll_call_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('roll_call_id')->constrained('hostel_roll_calls')->restrictOnDelete();
            $table->string('old_status', 10);
            $table->string('old_note', 255)->nullable();
            $table->string('changed_by_name')->nullable();
            $table->timestamps();
        });

        Schema::table('fee_structures', function (Blueprint $table): void {
            $table->boolean('hostel_only')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('fee_structures', function (Blueprint $table): void {
            $table->dropColumn('hostel_only');
        });
        Schema::dropIfExists('hostel_roll_call_changes');
        Schema::dropIfExists('hostel_roll_calls');
        Schema::dropIfExists('hostel_residencies');
        Schema::dropIfExists('hostel_rooms');
        Schema::dropIfExists('hostels');
    }
};
