<?php

namespace App\Services\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/** Limits a query to days in a way the database can use an index for. */
class Days
{
    /**
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function between(Builder $query, string $column, string $from, string $to): Builder
    {
        $query->where($column, '>=', $from)->where($column, '<', CarbonImmutable::parse($to)->addDay()->toDateString());

        return $query;
    }
}
