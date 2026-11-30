<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['student_documents', 'homework_submissions'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'original_filename')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->string('original_filename', 255)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['student_documents', 'homework_submissions'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'original_filename')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('original_filename');
                });
            }
        }
    }
};
