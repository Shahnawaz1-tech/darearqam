<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "My phone", so that people know which of their devices they take off the list. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_access_devices', fn (Blueprint $table) => $table->string('name', 60)->nullable());
    }

    public function down(): void
    {
        Schema::table('offline_access_devices', fn (Blueprint $table) => $table->dropColumn('name'));
    }
};
