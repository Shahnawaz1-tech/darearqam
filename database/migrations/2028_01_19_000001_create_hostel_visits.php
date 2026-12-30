<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hostel_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('hostel_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('visitor_name', 100);
            $table->string('relationship', 80);
            $table->dateTime('arrived_at');
            $table->dateTime('departed_at')->nullable();
            $table->string('recorded_by_name');
            $table->string('departure_by_name')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'hostel_id', 'arrived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hostel_visits');
    }
};
