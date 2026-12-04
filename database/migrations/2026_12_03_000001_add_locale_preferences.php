<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('locale', 2)->nullable()->after('email');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('default_locale', 2)->default('en')->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('default_locale');
        });
    }
};
