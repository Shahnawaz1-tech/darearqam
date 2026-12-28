<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A madrasa can send with a WhatsApp Business number of its own. Kept encrypted, so it is text and not JSON. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->text('whatsapp_settings')->nullable());
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('whatsapp_settings'));
    }
};
