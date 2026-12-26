<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform people besides the owner, and a second step when signing in. The
 * owner keeps the old flag, so without this column staff only lose their access.
 */
return new class extends Migration
{
    private const TWO_FACTOR = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('platform_role', 20)->nullable()->after('is_platform_admin');
            $table->text('two_factor_secret')->nullable()->after('password');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
        });
    }

    public function down(): void
    {
        // Undoing it would quietly open these accounts to anyone who knows the password.
        if (DB::table('users')->whereNotNull('two_factor_confirmed_at')->exists()) {
            throw new RuntimeException('Some accounts use two-factor sign-in, so this migration is not undone.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['platform_role', ...self::TWO_FACTOR]);
        });
    }
};
