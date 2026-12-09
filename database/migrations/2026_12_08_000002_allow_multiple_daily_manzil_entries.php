<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hifz_logs', function (Blueprint $table): void {
            $hasLegacyUnique = collect(Schema::getIndexes('hifz_logs'))
                ->contains(fn (array $index): bool => $index['name'] === 'hifz_student_date_type_unique');
            if ($hasLegacyUnique) {
                $table->dropUnique('hifz_student_date_type_unique');
            }
            $table->index(['tenant_id', 'student_id', 'date', 'type'], 'hifz_daily_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::table('hifz_logs', function (Blueprint $table): void {
            $table->dropIndex('hifz_daily_lookup_index');
        });
    }
};
