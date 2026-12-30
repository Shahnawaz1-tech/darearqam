<?php

namespace App\Services\Finance;

use DateTimeImmutable;
use DateTimeZone;
use IntlCalendar;
use InvalidArgumentException;
use RuntimeException;

/** Resolve proposed Umm al-Qura billing periods without changing issued invoices. */
final class HijriBillingPeriods
{
    /** @return list<array{calendar: string, key: string, starts_on: string, ends_before: string}>|null */
    public function preview(string $date): ?array
    {
        if (! class_exists(IntlCalendar::class)) {
            return null;
        }

        $calendar = IntlCalendar::createInstance('UTC', 'en_US@calendar=islamic-umalqura');
        if ($calendar === null || $calendar->getType() !== 'islamic-umalqura') {
            return null;
        }

        $calendar->setTime((new DateTimeImmutable($date.'T12:00:00Z'))->getTimestamp() * 1000);
        $year = (int) $calendar->get(IntlCalendar::FIELD_YEAR);
        $periods = [];
        foreach ([$year, $year + 1] as $previewYear) {
            for ($month = 1; $month <= 12; $month++) {
                $periods[] = $this->resolve($previewYear, $month);
            }
        }

        return $periods;
    }

    /**
     * Dates are Gregorian, with an exclusive end. A positive offset means the
     * local Hijri date is ahead of the calculated calendar by that many days.
     *
     * @return array{calendar: string, key: string, starts_on: string, ends_before: string}
     */
    public function resolve(int $year, int $month, int $offset = 0): array
    {
        if ($year < 1 || $year > 9998 || $month < 1 || $month > 12 || $offset < -2 || $offset > 2) {
            throw new InvalidArgumentException('Invalid Hijri period or day offset.');
        }

        if (! class_exists(IntlCalendar::class)) {
            throw new RuntimeException('The intl extension is required for Hijri billing periods.');
        }

        $nextYear = $month === 12 ? $year + 1 : $year;
        $nextMonth = $month === 12 ? 1 : $month + 1;

        return [
            'calendar' => 'islamic-umalqura',
            'key' => sprintf('%04d-%02d', $year, $month),
            'starts_on' => $this->start($year, $month)->modify(sprintf('%+d days', -$offset))->format('Y-m-d'),
            'ends_before' => $this->start($nextYear, $nextMonth)->modify(sprintf('%+d days', -$offset))->format('Y-m-d'),
        ];
    }

    private function start(int $year, int $month): DateTimeImmutable
    {
        $calendar = IntlCalendar::createInstance('UTC', 'en_US@calendar=islamic-umalqura');
        if ($calendar === null || $calendar->getType() !== 'islamic-umalqura') {
            throw new RuntimeException('The Umm al-Qura calendar is unavailable.');
        }

        $calendar->setLenient(false);
        $calendar->clear();
        $calendar->set(IntlCalendar::FIELD_YEAR, $year);
        $calendar->set(IntlCalendar::FIELD_MONTH, $month - 1);
        $calendar->set(IntlCalendar::FIELD_DAY_OF_MONTH, 1);
        $millis = $calendar->getTime();
        if ($millis === false || $calendar->get(IntlCalendar::FIELD_YEAR) !== $year
            || $calendar->get(IntlCalendar::FIELD_MONTH) !== $month - 1) {
            throw new RuntimeException('The Hijri date could not be resolved.');
        }

        return (new DateTimeImmutable('@'.(int) round($millis / 1000)))->setTimezone(new DateTimeZone('UTC'));
    }
}
