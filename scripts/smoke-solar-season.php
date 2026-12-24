#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: home zodiac season follows real Sun ingress instants (ART).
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

$cases = [
    ['2026-12-21 17:49:00', 'sagittarius', 'DEL 22 DE NOVIEMBRE AL 21 DE DICIEMBRE'],
    ['2026-12-21 17:50:00', 'sagittarius', 'DEL 22 DE NOVIEMBRE AL 21 DE DICIEMBRE'],
    ['2026-12-21 17:50:13', 'capricorn', 'DEL 21 DE DICIEMBRE AL 20 DE ENERO'],
    ['2026-12-21 17:51:00', 'capricorn', 'DEL 21 DE DICIEMBRE AL 20 DE ENERO'],
    ['2026-12-24 15:00:00', 'capricorn', 'DEL 21 DE DICIEMBRE AL 20 DE ENERO'],
    ['2026-01-19 22:44:00', 'capricorn', 'DEL 21 DE DICIEMBRE AL 19 DE ENERO'],
    ['2026-01-19 22:45:00', 'aquarius', 'DEL 19 DE ENERO AL 18 DE FEBRERO'],
    ['2026-04-19 22:39:06', 'taurus', 'DEL 19 DE ABRIL AL 20 DE MAYO'],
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

$config = require $root . '/config/app.php';
$astro = new AstroService($config);
$live = $astro->getSolarIngresses();
$liveSeason = SolarSeason::forMoment(new DateTimeImmutable('2026-12-24 15:00:00', $tz), $live, $tzName);
if ($liveSeason['slug'] !== 'capricorn' || $liveSeason['range'] !== 'DEL 21 DE DICIEMBRE AL 20 DE ENERO') {
    $failures[] = 'live/cached ingress list did not keep Capricorn 2026 on 24 Dec: '
        . $liveSeason['slug'] . ' / ' . $liveSeason['range'];
}

if ($failures !== []) {
    fwrite(STDERR, "smoke-solar-season failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "smoke-solar-season ok (" . count($cases) . " table cases + live overlay)\n";
