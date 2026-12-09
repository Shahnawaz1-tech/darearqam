<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_roll_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->unsignedBigInteger('sequence')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'class_id', 'academic_session_id'], 'student_roll_sequence_scope_unique');
        });

        DB::table('students')->select(['tenant_id', 'class_id', 'academic_session_id'])
            ->whereNotNull('class_id')->whereNotNull('academic_session_id')
            ->selectRaw('COUNT(*) as student_count')
            ->groupBy('tenant_id', 'class_id', 'academic_session_id')
            ->orderBy('tenant_id')->orderBy('class_id')->orderBy('academic_session_id')
            ->get()
            ->each(fn (object $row) => DB::table('student_roll_sequences')->insert([
                'tenant_id' => $row->tenant_id,
                'class_id' => $row->class_id,
                'academic_session_id' => $row->academic_session_id,
                'sequence' => $row->student_count,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('student_roll_sequences');
    }
};
