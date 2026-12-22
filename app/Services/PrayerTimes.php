<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Astronomical prayer times (the method published by PrayTimes.org): solar
 * declination and equation of time from the U.S. Naval Observatory
 * approximation. Accurate to about a minute at inhabited latitudes.
 */
class PrayerTimes
{
    /** Fajr angle, Isha angle, or minutes after Maghrib for Umm al-Qura. */
    public const METHODS = [
        'karachi' => ['fajr' => 18.0, 'isha' => 18.0],
        'mwl' => ['fajr' => 18.0, 'isha' => 17.0],
        'isna' => ['fajr' => 15.0, 'isha' => 15.0],
        'egypt' => ['fajr' => 19.5, 'isha' => 17.5],
        'makkah' => ['fajr' => 18.5, 'isha_minutes' => 90],
    ];

    /**
     * @param  string  $asr  "hanafi" (shadow twice the object) or "standard"
     * @return array<string, string|null> 24-hour local times; null where the sun never reaches the angle
     */
    public function for(DateTimeImmutable $date, float $latitude, float $longitude, string $timezone, string $method = 'karachi', string $asr = 'hanafi'): array
    {
        $config = self::METHODS[$method] ?? self::METHODS['karachi'];
        $local = $date->setTimezone(new DateTimeZone($timezone))->setTime(12, 0);
        $offset = $local->getOffset() / 3600;
        $julian = gmmktime(0, 0, 0, (int) $local->format('n'), (int) $local->format('j'), (int) $local->format('Y')) / 86400 + 2440587.5 - $longitude / 360;

        $sun = function (float $time) use ($julian): array {
            $d = $julian + $time / 24 - 2451545.0;
            $g = deg2rad(357.529 + 0.98560028 * $d);
            $q = fmod(280.459 + 0.98564736 * $d, 360);
            $l = deg2rad($q + 1.915 * sin($g) + 0.020 * sin(2 * $g));
            $e = deg2rad(23.439 - 0.00000036 * $d);
            $rightAscension = rad2deg(atan2(cos($e) * sin($l), cos($l))) / 15;
            $equation = $q / 15 - fmod($rightAscension + 24, 24);

            return ['declination' => asin(sin($e) * sin($l)), 'equation' => $equation - 24 * round($equation / 24)];
        };

        $noon = fn (float $time): float => 12 - $sun($time)['equation'];

        // Hour at which the sun is $angle degrees below the horizon.
        $atAngle = function (float $angle, float $time, int $direction) use ($sun, $noon, $latitude): ?float {
            $declination = $sun($time)['declination'];
            $phi = deg2rad($latitude);
            $cos = (-sin(deg2rad($angle)) - sin($declination) * sin($phi)) / (cos($declination) * cos($phi));

            return abs($cos) > 1 ? null : $noon($time) + $direction * rad2deg(acos($cos)) / 15;
        };

        $factor = $asr === 'standard' ? 1 : 2;
        $asrAngle = -rad2deg(atan(1 / ($factor + tan(abs(deg2rad($latitude) - $sun(15)['declination'])))));
        $maghrib = $atAngle(0.833, 18, 1);

        $times = [
            'fajr' => $atAngle($config['fajr'], 5, -1),
            'sunrise' => $atAngle(0.833, 6, -1),
            'dhuhr' => $noon(12),
            'asr' => $atAngle($asrAngle, 15, 1),
            'maghrib' => $maghrib,
            'isha' => isset($config['isha_minutes'])
                ? ($maghrib === null ? null : $maghrib + $config['isha_minutes'] / 60)
                : $atAngle($config['isha'], 19, 1),
        ];

        return array_map(function (?float $hours) use ($offset, $longitude): ?string {
            if ($hours === null) {
                return null;
            }
            $minutes = (int) round(($hours + $offset - $longitude / 15) * 60);
            $minutes = (($minutes % 1440) + 1440) % 1440;

            return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }, $times);
    }
}
