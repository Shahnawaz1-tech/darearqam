<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendances') || ! Schema::hasColumn('attendances', 'session')) {
            return;
        }

        $legacyIndexes = collect(Schema::getIndexes('attendances'))
            ->filter(fn (array $index): bool => $index['unique']
                && $index['columns'] === ['student_id', 'date', 'class_id'])
            ->pluck('name')
            ->all();

        foreach ($legacyIndexes as $indexName) {
            Schema::table('attendances', function (Blueprint $table) use ($indexName): void {
                $table->dropUnique($indexName);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('attendances')) {
            return;
        }

        $legacyIndexExists = collect(Schema::getIndexes('attendances'))
            ->contains(fn (array $index): bool => $index['unique']
                && $index['columns'] === ['student_id', 'date', 'class_id']);
        if ($legacyIndexExists) {
            return;
        }

        $hasMultipleSessions = DB::table('attendances')
            ->select('student_id', 'date', 'class_id')
            ->groupBy('student_id', 'date', 'class_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        if ($hasMultipleSessions) {
            return;
        }

        Schema::table('attendances', function (Blueprint $table): void {
            $table->unique(['student_id', 'date', 'class_id']);
        });
    }
};
