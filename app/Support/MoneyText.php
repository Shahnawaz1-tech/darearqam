<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Amounts, months and days as they are written on prints, in the reader's language. */
class MoneyText
{
    public static function rupees(int $amount): string
    {
        return __('Rs :amount', ['amount' => ($amount < 0 ? '−' : '').number_format(abs($amount))]);
    }

    public static function month(?string $month): string
    {
        return $month === null
            ? '—'
            : CarbonImmutable::parse("{$month}-01")->settings(['locale' => app()->getLocale()])->isoFormat('MMMM YYYY');
    }

    public static function day(?DateTimeInterface $day): string
    {
        return $day === null ? '—' : CarbonImmutable::instance($day)->settings(['locale' => app()->getLocale()])->isoFormat('D MMMM YYYY');
    }

    public static function method(string $method): string
    {
        return match ($method) {
            'cash' => __('Cash'),
            'bank' => __('Bank'),
            'card' => __('Card'),
            'mobile' => __('Mobile wallet'),
            default => __('Other way'),
        };
    }
}
