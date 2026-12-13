#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: Spanish y→e / o→u euphony + cielo lunar waxing-crescent copy.
 *
 * Guards Hostinger deploys against literal "y invita" regressions.
 *
 * Usage:
 *   php scripts/smoke-spanish-conjunctions.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap/app.php';

use App\Support\LunarPhaseCopy;
use App\Support\SpanishConjunction;

$failures = [];

$casesY = [
    ['invita', 'e'],
    ['hijos', 'e'],
    ['independencia', 'e'],
    ['honestidad', 'y'], // /o/ sound — keep y
    ['horizonte', 'y'],
    ['hierro', 'y'], // hie- keeps y
    ['hiato', 'y'], // hia- keeps y
    ['yegua', 'y'],
    ['vínculos', 'y'],
];

foreach ($casesY as [$word, $expect]) {
    $got = SpanishConjunction::y($word);
    if ($got !== $expect) {
        $failures[] = "y({$word}): expected {$expect}, got {$got}";
    }
}

$casesO = [
    ['otros', 'u'],
    ['hojas', 'u'],
    ['once', 'u'],
    ['plata', 'o'],
    ['amor', 'o'],
];

foreach ($casesO as [$word, $expect]) {
    $got = SpanishConjunction::o($word);
    if ($got !== $expect) {
        $failures[] = "o({$word}): expected {$expect}, got {$got}";
    }
}

$joined = SpanishConjunction::joinY('La Luna crece', 'invita a nutrir');
if ($joined !== 'La Luna crece e invita a nutrir') {
    $failures[] = 'joinY(crece, invita…): expected "e invita", got: ' . $joined;
}

$joinedO = SpanishConjunction::joinO('plata', 'oro');
if ($joinedO !== 'plata u oro') {
    $failures[] = 'joinO(plata, oro): expected "u oro", got: ' . $joinedO;
}

$waxing = LunarPhaseCopy::phaseBlurb('waxing-crescent');
if (!str_contains($waxing, 'e invita')) {
    $failures[] = 'waxing-crescent blurb must contain "e invita"; got: ' . $waxing;
}
if (str_contains($waxing, 'y invita')) {
    $failures[] = 'waxing-crescent blurb must not contain "y invita"; got: ' . $waxing;
}

$aquarius = LunarPhaseCopy::moonSignGloss('aquarius');
if (!str_contains($aquarius, 'e independencia')) {
    $failures[] = 'aquarius gloss must contain "e independencia"; got: ' . $aquarius;
}
if (str_contains($aquarius, 'y independencia')) {
    $failures[] = 'aquarius gloss must not contain "y independencia"; got: ' . $aquarius;
}

$full = LunarPhaseCopy::fullBlurb('waxing-crescent', 'aquarius', 'Acuario');
if (!str_contains($full, 'e invita') || !str_contains($full, 'e independencia')) {
    $failures[] = 'fullBlurb waxing+aquarius missing e-forms; got: ' . $full;
}

if ($failures !== []) {
    fwrite(STDERR, "\nSMOKE FAIL — Spanish conjunction / lunar copy:\n");
    foreach ($failures as $row) {
        fwrite(STDERR, '  - ' . $row . "\n");
    }
    exit(1);
}

fwrite(STDOUT, "OK  SpanishConjunction y/e and o/u cases\n");
fwrite(STDOUT, "OK  LunarPhaseCopy waxing-crescent → e invita\n");
fwrite(STDOUT, "OK  LunarPhaseCopy aquarius → e independencia\n");
fwrite(STDOUT, "\nSMOKE PASS — Spanish conjunctions are euphony-safe.\n");
exit(0);
