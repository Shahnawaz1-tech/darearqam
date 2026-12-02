<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->string('code', 30)->nullable()->after('name');
            $table->text('description')->nullable()->after('code');
            $table->foreignId('teacher_id')->nullable()->after('description')
                ->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('teacher_id');
            $table->index(['tenant_id', 'class_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'class_id', 'is_active']);
            $table->dropConstrainedForeignId('teacher_id');
            $table->dropColumn(['code', 'description', 'is_active']);
        });
    }
};
