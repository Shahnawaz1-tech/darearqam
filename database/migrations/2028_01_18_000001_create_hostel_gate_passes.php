<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hostel_gate_passes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('hostel_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->dateTime('issued_at');
            $table->date('expected_on');
            $table->string('reason', 255);
            $table->dateTime('returned_at')->nullable();
            $table->string('issued_by_name');
            $table->string('returned_by_name')->nullable();
            $table->unsignedBigInteger('open_student_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'open_student_id']);
            $table->index(['tenant_id', 'hostel_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hostel_gate_passes');
    }
};
