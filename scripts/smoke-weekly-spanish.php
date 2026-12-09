#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: weekly horoscope Spanish purity across all 12 signs.
 *
 * Fails (exit 1) if rendered day/panorama/keywords/insights/theme copy matches
 * WeeklySpanishAuthor::englishBanPatterns() — English planet names, "routine",
 * "rest", "energy", "active", "house", "Perspective", "Momentum", etc.
 *
 * Usage:
 *   php scripts/smoke-weekly-spanish.php
 *   php scripts/smoke-weekly-spanish.php --fixtures-only
 *   php scripts/smoke-weekly-spanish.php --live
 */

$root = dirname(__DIR__);
require $root . '/bootstrap/app.php';

use App\Services\AstroService;
use App\Support\HoroscopeLocalizer;
use App\Support\LiveSkyAligner;
use App\Support\WeeklySpanishAuthor;

$fixturesOnly = in_array('--fixtures-only', $argv, true);
$forceLive = in_array('--live', $argv, true) || !$fixturesOnly;

$signs = [
    'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo',
    'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces',
];

$failures = [];
$localizer = new HoroscopeLocalizer();

// --- Fixture path (always runs): synthetic FreeAstroAPI-shaped week ---
$fixture = fixtureWeeklyPayload('aries');
$authored = $localizer->localize($fixture, 'es');
$fixtureLeaks = auditPayload($authored, 'fixture:aries');
if ($fixtureLeaks !== []) {
    $failures[] = ['sign' => 'fixture:aries', 'leaks' => $fixtureLeaks];
}

// Extra fixtures with freeform aspect English that lexicon patches used to miss.
foreach (['taurus', 'scorpio', 'pisces'] as $fxSign) {
    $fx = fixtureWeeklyPayload($fxSign, freeformAspect: true);
    $authoredFx = $localizer->localize($fx, 'es');
    $leaks = auditPayload($authoredFx, 'fixture:' . $fxSign);
    if ($leaks !== []) {
        $failures[] = ['sign' => 'fixture:' . $fxSign, 'leaks' => $leaks];
    }
}

if ($forceLive && !$fixturesOnly) {
    $config = require $root . '/config/app.php';
    $astro = new AstroService($config);
    if (!$astro->hasApiKey()) {
        fwrite(STDERR, "FAIL: FREE_ASTRO_API_KEY missing; cannot run live 12-sign smoke.\n");
        exit(1);
    }

    $sky = null;
    try {
        $sky = $astro->getDailySky();
    } catch (Throwable $e) {
        $sky = null;
    }

    foreach ($signs as $i => $sign) {
        if ($i > 0) {
            usleep(350_000);
        }
        $raw = $astro->getWeeklySignHoroscope($sign, null, 'en');
        if (!empty($raw['error'])) {
            $failures[] = [
                'sign' => $sign,
                'leaks' => ['API error: ' . (string) ($raw['message'] ?? 'unknown')],
            ];
            continue;
        }
        $data = is_array($raw['data'] ?? null) ? $raw['data'] : $raw;
        if (!is_array($data)) {
            $failures[] = ['sign' => $sign, 'leaks' => ['Invalid weekly payload']];
            continue;
        }
        $localized = $localizer->localize($data, 'es');
        if ($sky !== null) {
            $localized = (new LiveSkyAligner())->align($localized, $sky, 'es');
        }
        $leaks = auditPayload($localized, $sign);
        if ($leaks !== []) {
            $failures[] = ['sign' => $sign, 'leaks' => $leaks];
        } else {
            fwrite(STDOUT, "OK  {$sign}\n");
        }
    }
} else {
    fwrite(STDOUT, "OK  fixtures-only (skipped live API)\n");
}

if ($failures !== []) {
    fwrite(STDERR, "\nSMOKE FAIL — English leaks in weekly Spanish copy:\n");
    foreach ($failures as $row) {
        fwrite(STDERR, '  [' . $row['sign'] . '] ' . implode(', ', $row['leaks']) . "\n");
    }
    exit(1);
}

fwrite(STDOUT, "\nSMOKE PASS — all checked signs are Spanish-clean.\n");
exit(0);

/**
 * @param array<string, mixed> $data
 * @return list<string>
 */
function auditPayload(array $data, string $label): array
{
    $chunks = [];
    $content = is_array($data['content'] ?? null) ? $data['content'] : [];
    foreach (['weekly_summary', 'text', 'overview', 'theme'] as $k) {
        if (!empty($content[$k]) && is_string($content[$k])) {
            $chunks[] = $content[$k];
        }
    }
    if (is_array($content['keywords'] ?? null)) {
        $chunks[] = implode(' ', array_map('strval', $content['keywords']));
    }
    if (is_array($content['supporting_insights'] ?? null)) {
        foreach ($content['supporting_insights'] as $line) {
            if (is_string($line)) {
                $chunks[] = $line;
            }
        }
    }

    $dayBuckets = [];
    if (isset($data['days']) && is_array($data['days'])) {
        $dayBuckets[] = $data['days'];
    }
    if (isset($data['personal']['days']) && is_array($data['personal']['days'])) {
        $dayBuckets[] = $data['personal']['days'];
    }
    foreach ($dayBuckets as $days) {
        foreach ($days as $day) {
            if (!is_array($day)) {
                continue;
            }
            $dayContent = is_array($day['content'] ?? null) ? $day['content'] : [];
            foreach (['text', 'theme', 'love', 'career', 'money', 'health'] as $k) {
                if (!empty($dayContent[$k]) && is_string($dayContent[$k])) {
                    $chunks[] = $dayContent[$k];
                }
            }
            if (!empty($day['weekday_label']) && is_string($day['weekday_label'])) {
                $chunks[] = $day['weekday_label'];
            }
        }
    }

    $blob = implode("\n", $chunks);
    $leaks = WeeklySpanishAuthor::findEnglishLeaks($blob);
    if ($leaks !== [] && $label !== '') {
        // include a short excerpt for debugging
        return $leaks;
    }

    return $leaks;
}

/**
 * @return array<string, mixed>
 */
function fixtureWeeklyPayload(string $sign, bool $freeformAspect = false): array
{
    $days = [];
    $weekStart = new DateTimeImmutable('monday this week');
    if ((int) $weekStart->format('N') !== 1) {
        $weekStart = $weekStart->modify('last monday');
    }
    $templates = [
        "With the Moon in Scorpio (Waning Gibbous), {sign} picks up the day's sky through a fire lens. Your ruler Mars is in a challenging condition from the 12th house, shaping today's career direction. For {sign}, this works best through initiative and visible action. Center your decisions on career and use initiative and visible action to convert momentum into concrete results.",
        "With the Moon in Sagittarius (Last Quarter), {sign} picks up the day's sky through a earth lens. Venus activating your 1st house prioritizes routine, rest, and energy regulation. For {sign}, this works best through active routines. Center your decisions on health and use active routines to convert momentum into concrete results.",
        "With the Moon in Capricorn (New Moon), {sign} picks up the day's sky through a air lens. Your ruler Venus is in a supportive condition from the 7th house, shaping today's love direction. For {sign}, this works best through reliability and follow-through. Center your decisions on love and use reliability and follow-through to convert momentum into concrete results.",
    ];
    if ($freeformAspect) {
        $templates[] = "With the Moon in Leo (Full Moon), {sign} picks up the day's sky through a water lens. Venus Conjunction Saturn fuses with amplified desire for comfort purchases —if you stay direct and calm. For {sign}, this works best through resource stewardship. Center your decisions on money and use resource stewardship to convert momentum into concrete results.";
    }

    for ($i = 0; $i < 7; $i++) {
        $date = $weekStart->modify('+' . $i . ' day');
        $text = str_replace(
            '{sign}',
            ucfirst($sign),
            $templates[$i % count($templates)]
        );
        $days[] = [
            'date' => $date->format('Y-m-d'),
            'weekday' => strtolower($date->format('l')),
            'scores' => [
                'overall' => 40 + ($i * 3),
                'love' => 30 + $i,
                'career' => 50 - $i,
                'money' => 45,
                'health' => 55 + ($i % 3),
            ],
            'structured' => [
                'planet_id' => $i % 2 === 0 ? 'mars' : 'venus',
                'house' => $i % 2 === 0 ? 12 : 1,
                'focus' => ['career', 'health', 'love', 'money'][$i % 4],
                'kind' => $i % 2 === 0 ? 'ruler_challenging' : 'planet_activate',
                'condition' => $i % 2 === 0 ? 'challenging' : null,
                'score' => 50,
            ],
            'content' => [
                'text' => $text,
                'theme' => 'Energy',
                'keywords' => ['Momentum', 'Perspective', 'Initiative', 'Clarity'],
                'supporting_insights' => [
                    'Good window for presenting, pitching, or sharing a personal update with confidence and warmth.',
                ],
            ],
            'lucky' => [
                'color' => ['key' => 'green', 'label' => 'Green'],
                'number' => 7,
                'time_window' => ['display' => '9am - 1pm'],
            ],
        ];
    }

    return [
        'sign' => $sign,
        'period' => [
            'start' => $days[0]['date'],
            'end' => $days[6]['date'],
            'days' => 7,
        ],
        'scores' => [
            'overall' => 48,
            'love' => 42,
            'career' => 44,
            'money' => 50,
            'health' => 58,
        ],
        'content' => [
            'text' => $days[3]['content']['text'],
            'weekly_summary' => $days[3]['content']['text'],
            'theme' => 'Momentum',
            'keywords' => ['Momentum', 'Perspective', 'Energy', 'Routine', 'Rest'],
            'supporting_insights' => [
                'Nourishment, rest, and a bit of play make motivation steadier and reduce emotional noise.',
            ],
        ],
        'lucky' => [
            'color' => 'Green',
            'number' => 7,
            'time' => '9am - 1pm',
        ],
        'days' => $days,
    ];
}
