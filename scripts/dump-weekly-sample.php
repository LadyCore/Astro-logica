<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/app.php';

$config = require dirname(__DIR__) . '/config/app.php';
$astro = new App\Services\AstroService($config);
$sign = $argv[1] ?? 'aries';
$raw = $astro->getWeeklySignHoroscope($sign, null, 'en');
if (!empty($raw['error'])) {
    fwrite(STDERR, json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
    exit(1);
}
$data = is_array($raw['data'] ?? null) ? $raw['data'] : $raw;
$loc = (new App\Support\HoroscopeLocalizer())->localize($data, 'es');
$c = is_array($loc['content'] ?? null) ? $loc['content'] : [];
echo "THEME: " . ($c['theme'] ?? '') . "\n";
echo "KW: " . implode(' · ', array_map('strval', $c['keywords'] ?? [])) . "\n";
echo "PANORAMA:\n" . ($c['weekly_summary'] ?? '') . "\n\n";
echo "INSIGHTS:\n" . implode("\n", array_map('strval', $c['supporting_insights'] ?? [])) . "\n\n";
foreach (($loc['days'] ?? []) as $d) {
    if (!is_array($d)) {
        continue;
    }
    $label = (string) ($d['weekday_label'] ?? $d['weekday'] ?? '');
    $text = (string) (($d['content']['text'] ?? ''));
    echo $label . ' | ' . $text . "\n";
}
$blob = ($c['weekly_summary'] ?? '') . "\n" . implode("\n", array_map(
    static fn ($d) => is_array($d) ? (string) ($d['content']['text'] ?? '') : '',
    $loc['days'] ?? []
));
$leaks = App\Support\WeeklySpanishAuthor::findEnglishLeaks($blob);
echo "\nLEAKS: " . ($leaks === [] ? 'none' : implode(', ', $leaks)) . "\n";
