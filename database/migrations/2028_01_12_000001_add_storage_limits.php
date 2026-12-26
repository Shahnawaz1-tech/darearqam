<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How much room the files of a madrasa may take. Everything stays empty, which means no limit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            // In MB, so that half a GB is possible too.
            $table->unsignedInteger('storage_limit')->nullable();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->unsignedInteger('storage_limit_override')->nullable();
            // What its files take, kept up with every upload. Null: not counted yet. See MadrasaStorage.
            $table->unsignedBigInteger('storage_bytes')->nullable();
            $table->timestamp('storage_counted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['storage_limit_override', 'storage_bytes', 'storage_counted_at']);
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('storage_limit');
        });
    }
};
