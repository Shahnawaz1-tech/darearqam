<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the platform owner writes down about a madrasa, and what is needed to
 * bring a deleted one back. Only new, empty columns: no existing row changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            // The number on its government or board certificate.
            $table->string('registration_number', 60)->nullable()->unique();
            $table->string('whatsapp', 40)->nullable();
            // Two letters, as in ISO 3166.
            $table->char('country', 2)->nullable();
            // A deleted madrasa keeps all its records under the status "deleted".
            $table->timestamp('deleted_at')->nullable();
            $table->string('status_before_deletion', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['registration_number']);
            $table->dropColumn(['registration_number', 'whatsapp', 'country', 'deleted_at', 'status_before_deletion']);
        });
    }
};
