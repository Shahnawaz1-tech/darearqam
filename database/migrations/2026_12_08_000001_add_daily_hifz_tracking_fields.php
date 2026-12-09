<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hifz_logs', function (Blueprint $table): void {
            $table->unsignedTinyInteger('para')->nullable();
            $table->unsignedSmallInteger('page_from')->nullable();
            $table->unsignedSmallInteger('page_to')->nullable();
            $table->unsignedTinyInteger('line_from')->nullable();
            $table->unsignedTinyInteger('line_to')->nullable();
            $table->unsignedSmallInteger('total_lines')->nullable();
            $table->unsignedSmallInteger('mistakes')->default(0);
            $table->unsignedSmallInteger('prompts')->default(0);
            $table->string('grade', 30)->nullable();
            $table->boolean('grade_overridden')->default(false);
            $table->string('status', 20)->default('completed');
            $table->string('not_done_reason', 255)->nullable();
            $table->boolean('para_completed')->default(false);
            $table->date('para_completed_at')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('hifz_settings')->nullable();
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->unsignedTinyInteger('completed_para_count')->default(0);
            $table->date('hifz_completion_date')->nullable();
            $table->date('dastarbandi_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn(['completed_para_count', 'hifz_completion_date', 'dastarbandi_date']);
        });
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('hifz_settings'));
        Schema::table('hifz_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn([
                'para', 'page_from', 'page_to', 'line_from', 'line_to', 'total_lines',
                'mistakes', 'prompts', 'grade', 'grade_overridden', 'status', 'not_done_reason', 'para_completed', 'para_completed_at',
            ]);
        });
    }
};
