<?php

namespace App\Services;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use IntlDateFormatter;

/**
 * Prayer times and the Hijri date where the madrasa is. The place is saved with
 * the details of the madrasa or on its website: both are one record.
 */
class MadrasaPrayerTimes
{
    public function __construct(
        private readonly HomepageSettings $settings,
        private readonly HomepageContent $content,
        private readonly PrayerTimes $times,
    ) {}

    /**
     * @param  CarbonImmutable  $day  In the time zone of the madrasa.
     * @return array{city: string|null, hijri: string|null, times: list<array{name: string, time: string}>} No times until there is a place.
     */
    public function on(CarbonImmutable $day, Tenant $madrasa): array
    {
        $place = $this->settings->get()['prayer'];
        $latitude = $place['latitude'] ?? $madrasa->prayer_latitude;
        $longitude = $place['longitude'] ?? $madrasa->prayer_longitude;
        $times = $latitude === null || $longitude === null ? [] : $this->times->for(
            $day->toDateTimeImmutable(), (float) $latitude, (float) $longitude, $day->timezone->getName(), $place['method'], $place['asr'],
        );
        unset($times['sunrise']);

        return [
            'city' => $this->content->pick($place['city']) ?: $madrasa->prayer_city,
            // Where the moon is sighted on another day than the calendar says.
            'hijri' => $this->hijri($day->addDays((int) $place['hijri_offset'])),
            'times' => array_map(
                fn (string $name, string $time): array => ['name' => $name, 'time' => $time],
                array_keys(array_filter($times)),
                array_filter($times),
            ),
        ];
    }

    private function hijri(CarbonImmutable $day): ?string
    {
        if (! class_exists(IntlDateFormatter::class)) {
            return null;
        }
        $formatter = new IntlDateFormatter(app()->getLocale().'_PK@calendar=islamic-umalqura;numbers=latn', IntlDateFormatter::LONG, IntlDateFormatter::NONE, $day->timezone->getName(), IntlDateFormatter::TRADITIONAL, 'd MMMM yyyy');

        return $formatter->format($day) ?: null;
    }
}
