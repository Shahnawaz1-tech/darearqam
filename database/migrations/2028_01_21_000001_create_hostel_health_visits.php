<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hostel_health_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('hostel_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('visited_on');
            $table->string('category', 20);
            $table->date('follow_up_on')->nullable();
            $table->date('completed_on')->nullable();
            $table->string('recorded_by_name');
            $table->string('completed_by_name')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'hostel_id', 'visited_on'], 'hostel_health_visit_day_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hostel_health_visits');
    }
};
