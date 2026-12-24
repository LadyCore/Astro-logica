<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Approximate Sun-ingress calendar dates used only to choose sky-events queries.
 * Displayed season times must still come from a verified API or table instant.
 */
final class SolarIngressHint
{
    /** @var array<string, int> */
    public const SIGN_LONGITUDE = [
        'aries' => 0,
        'taurus' => 30,
        'gemini' => 60,
        'cancer' => 90,
        'leo' => 120,
        'virgo' => 150,
        'libra' => 180,
        'scorpio' => 210,
        'sagittarius' => 240,
        'capricorn' => 270,
        'aquarius' => 300,
        'pisces' => 330,
    ];

    /**
     * @return list<array{sign:string,date:string}>
     */
    public static function datesForYear(int $year, string $timezone): array
    {
        $tz = new \DateTimeZone($timezone);
        $hints = [];
        foreach (self::SIGN_LONGITUDE as $sign => $longitude) {
            $guess = self::guessIngress($year, $sign, $longitude, $tz);
            if ($guess !== null) {
                $hints[] = ['sign' => $sign, 'date' => $guess->format('Y-m-d')];
            }
        }

        return $hints;
    }

    private static function guessIngress(
        int $year,
        string $sign,
        int $longitude,
        \DateTimeZone $tz
    ): ?\DateTimeImmutable {
        $monthDay = [
            'aquarius' => [1, 20],
            'pisces' => [2, 19],
            'aries' => [3, 20],
            'taurus' => [4, 20],
            'gemini' => [5, 21],
            'cancer' => [6, 21],
            'leo' => [7, 22],
            'virgo' => [8, 23],
            'libra' => [9, 23],
            'scorpio' => [10, 23],
            'sagittarius' => [11, 22],
            'capricorn' => [12, 21],
        ];
        [$month, $day] = $monthDay[$sign];
        $start = new \DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day), $tz);
        $start = $start->modify('-3 days');
        $prevLon = self::sunLongitude($start->getTimestamp());

        for ($i = 1; $i <= 8 * 24; $i++) {
            $moment = $start->modify('+' . $i . ' hours');
            $lon = self::sunLongitude($moment->getTimestamp());
            if (self::crossed($prevLon, $lon, $longitude)) {
                return $moment;
            }
            $prevLon = $lon;
        }

        return null;
    }

    private static function crossed(float $prev, float $now, int $target): bool
    {
        $prevDelta = self::delta($prev, $target);
        $nowDelta = self::delta($now, $target);

        return $prevDelta < 0 && $nowDelta >= 0;
    }

    private static function delta(float $longitude, int $target): float
    {
        $delta = $longitude - $target;
        if ($delta > 180) {
            $delta -= 360;
        }
        if ($delta < -180) {
            $delta += 360;
        }

        return $delta;
    }

    /** Low-precision apparent solar longitude, used only as a date hint. */
    private static function sunLongitude(int $timestamp): float
    {
        $jd = $timestamp / 86400.0 + 2440587.5;
        $t = ($jd - 2451545.0) / 36525.0;
        $l0 = 280.46646 + 36000.76983 * $t + 0.0003032 * $t * $t;
        $m = 357.52911 + 35999.05029 * $t - 0.0001537 * $t * $t;
        $mRad = deg2rad(fmod($m, 360.0));
        $c = (1.914602 - 0.004817 * $t - 0.000014 * $t * $t) * sin($mRad)
            + (0.019993 - 0.000101 * $t) * sin(2 * $mRad)
            + 0.000289 * sin(3 * $mRad);
        $true = $l0 + $c;
        $omega = 125.04 - 1934.136 * $t;
        $lambda = $true - 0.00569 - 0.00478 * sin(deg2rad($omega));
        $lambda = fmod($lambda, 360.0);
        if ($lambda < 0) {
            $lambda += 360.0;
        }

        return $lambda;
    }
}
