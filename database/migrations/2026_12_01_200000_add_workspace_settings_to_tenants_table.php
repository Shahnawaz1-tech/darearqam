<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (! Schema::hasColumn('tenants', 'tagline')) {
                $table->string('tagline', 180)->nullable();
            }

            if (! Schema::hasColumn('tenants', 'contact_email')) {
                $table->string('contact_email')->nullable();
            }

            if (! Schema::hasColumn('tenants', 'contact_phone')) {
                $table->string('contact_phone', 40)->nullable();
            }

            if (! Schema::hasColumn('tenants', 'address')) {
                $table->text('address')->nullable();
            }

            if (! Schema::hasColumn('tenants', 'timezone')) {
                $table->string('timezone', 60)->default('Asia/Karachi');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'tagline',
                'contact_email',
                'contact_phone',
                'address',
            ]);
        });
    }
};
