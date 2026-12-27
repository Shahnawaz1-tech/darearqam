<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            // Null: in the shared database. See App\Tenancy\MadrasaDatabases.
            $table->string('database_state', 20)->nullable();
            $table->string('database_name', 64)->nullable()->unique();
            // The step it is at, or what went wrong.
            $table->string('database_note', 500)->nullable();
            $table->timestamp('database_since')->nullable();
            // Kept here only for a madrasa with a database of its own; the others are counted when asked.
            $table->unsignedInteger('students_count')->nullable();
            $table->unsignedInteger('branches_count')->nullable();
        });

        // Which madrasa a certificate, card or device belongs to, for links that open without a
        // sign-in. Only for madrasas with a database of their own.
        Schema::create('madrasa_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->char('code_hash', 64);
            $table->timestamps();
            $table->unique(['kind', 'code_hash']);
        });

        // A branch can be in another database than the membership, so the Branch model
        // now refuses what this link refused: deleting a branch that someone belongs to.
        Schema::table('tenant_user', function (Blueprint $table) {
            $table->dropForeign(['branch_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('tenants')->whereNotNull('database_state')->exists()) {
            throw new RuntimeException('A madrasa still has a database of its own. Undoing this would lose the way to its records.');
        }

        Schema::table('tenant_user', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
        });
        Schema::dropIfExists('madrasa_codes');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['database_name']);
            $table->dropColumn(['database_state', 'database_name', 'database_note', 'database_since', 'students_count', 'branches_count']);
        });
    }
};
