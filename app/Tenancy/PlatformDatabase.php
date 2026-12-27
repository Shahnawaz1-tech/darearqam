<?php

namespace App\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The database with the accounts, memberships, plans and everything else that
 * does not belong to one madrasa. Use this instead of DB for those tables: DB
 * means the active madrasa's database, which can be another one.
 */
final class PlatformDatabase
{
    public static function name(): string
    {
        return app(MadrasaDatabases::class)->platformName();
    }

    public static function connection(): Connection
    {
        return DB::connection(self::name());
    }

    public static function table(string $table): Builder
    {
        return self::connection()->table($table);
    }
}
