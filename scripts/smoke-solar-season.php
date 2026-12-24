#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: home zodiac season follows real Sun ingress instants (ART).
 * Fails if the old fixed month-day table would decide the season.
 *
 * Usage:
 *   php scripts/smoke-solar-season.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap/app.php';

use App\Services\AstroService;
use App\Support\SolarSeason;

$failures = [];
$tzName = 'America/Argentina/Buenos_Aires';
$tz = new DateTimeZone($tzName);
$table = require $root . '/config/solar_ingress.php';
$ingresses = is_array($table['ingresses'] ?? null) ? $table['ingresses'] : [];

$guardFiles = [
    $root . '/app/Controllers/HomeController.php',
    $root . '/app/Support/SolarSeason.php',
    $root . '/app/Services/AstroService.php',
];
foreach ($guardFiles as $file) {
    $src = (string) file_get_contents($file);
    foreach (["'start' => 1222", '1222', 'DEL 22 DE DICIEMBRE AL 19 DE ENERO', 'Approximate tropical'] as $needle) {
        if (str_contains($src, $needle)) {
            $failures[] = basename($file) . " still contains old fixed-table marker: {$needle}";
        }
    }
}

$cases = [
    ['2026-12-21 17:49:00', 'sagittarius', 'DEL 22 DE NOVIEMBRE AL 21 DE DICIEMBRE'],
    ['2026-12-21 17:50:00', 'sagittarius', 'DEL 22 DE NOVIEMBRE AL 21 DE DICIEMBRE'],
    ['2026-12-21 17:50:13', 'capricorn', 'DEL 21 DE DICIEMBRE AL 20 DE ENERO'],
    ['2026-12-21 17:51:00', 'capricorn', 'DEL 21 DE DICIEMBRE AL 20 DE ENERO'],
    ['2026-12-21 18:00:00', 'capricorn', 'DEL 21 DE DICIEMBRE AL 20 DE ENERO'],
    ['2026-12-24 15:00:00', 'capricorn', 'DEL 21 DE DICIEMBRE AL 20 DE ENERO'],
    ['2026-01-19 22:44:00', 'capricorn', 'DEL 21 DE DICIEMBRE AL 19 DE ENERO'],
    ['2026-01-19 22:45:00', 'aquarius', 'DEL 19 DE ENERO AL 18 DE FEBRERO'],
    ['2026-04-19 22:39:06', 'taurus', 'DEL 19 DE ABRIL AL 20 DE MAYO'],
    // After the previous table end (Aquarius 2032-01-20).
    ['2032-02-18 23:32:00', 'aquarius', 'DEL 20 DE ENERO AL 18 DE FEBRERO'],
    ['2032-02-18 23:32:12', 'pisces', 'DEL 18 DE FEBRERO AL 19 DE MARZO'],
    ['2032-06-21 12:00:00', 'cancer', 'DEL 20 DE JUNIO AL 22 DE JULIO'],
];

foreach ($cases as [$stamp, $slug, $range]) {
    $moment = new DateTimeImmutable($stamp, $tz);
    $season = SolarSeason::forMoment($moment, $ingresses, $tzName);
    if ($season['slug'] !== $slug) {
        $failures[] = "{$stamp}: expected {$slug}, got {$season['slug']}";
    }
    if ($season['range'] !== $range) {
        $failures[] = "{$stamp}: expected range {$range}, got {$season['range']}";
    }
}

$empty = SolarSeason::forMoment(new DateTimeImmutable('2026-12-24 15:00:00', $tz), [], $tzName);
if ($empty['slug'] !== '' || $empty['range'] !== 'INGRESO NO CONFIRMADO') {
    $failures[] = 'empty ingress list invented a season: ' . $empty['slug'] . ' / ' . $empty['range'];
}

$afterTable = SolarSeason::forMoment(
    new DateTimeImmutable('2037-03-01 12:00:00', $tz),
    $ingresses,
    $tzName
);
if ($afterTable['slug'] !== '' || $afterTable['slug'] === 'aquarius') {
    $failures[] = 'unbracketed moment after table end kept a stale season: '
        . $afterTable['slug'] . ' / ' . $afterTable['range'];
}

// Old table: 21 Dec evening 2026 was still Sagittarius. Real ingress is Capricorn.
$oldWouldBeSagittarius = SolarSeason::forMoment(
    new DateTimeImmutable('2026-12-21 18:00:00', $tz),
    $ingresses,
    $tzName
);
if ($oldWouldBeSagittarius['slug'] === 'sagittarius') {
    $failures[] = '21 Dec 2026 18:00 ART still matches the old fixed table (Sagittarius)';
}

$config = require $root . '/config/app.php';
$astro = new AstroService($config);
$live = $astro->getSolarIngresses(new DateTimeImmutable('2026-12-24 15:00:00', $tz));
$liveSeason = SolarSeason::forMoment(new DateTimeImmutable('2026-12-24 15:00:00', $tz), $live, $tzName);
if ($liveSeason['slug'] !== 'capricorn' || $liveSeason['range'] !== 'DEL 21 DE DICIEMBRE AL 20 DE ENERO') {
    $failures[] = 'live/cached ingress list did not keep Capricorn 2026 on 24 Dec: '
        . $liveSeason['slug'] . ' / ' . $liveSeason['range'];
}

if ($failures !== []) {
    fwrite(STDERR, "smoke-solar-season failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "smoke-solar-season ok (" . count($cases) . " table cases + old-table guards)\n";
