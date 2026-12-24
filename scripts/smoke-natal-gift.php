#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: natal gift winner selection, preview isolation, email capture.
 * Does not call FreeAstroAPI and does not spend report credits.
 *
 * Usage: php scripts/smoke-natal-gift.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap/app.php';

use App\Support\NatalGiftStore;
use App\Support\PsychologicalReportPdfBranding;

$fail = 0;
$assert = static function (bool $ok, string $label) use (&$fail): void {
    if ($ok) {
        echo "PASS  {$label}\n";
        return;
    }
    echo "FAIL  {$label}\n";
    $fail++;
};

$tmp = sys_get_temp_dir() . '/astro-natal-gift-smoke-' . bin2hex(random_bytes(4));
@mkdir($tmp, 0775, true);
NatalGiftStore::setDirectory($tmp);
NatalGiftStore::resetForTests();

$config = require $root . '/config/app.php';
$config['timezone'] = 'America/Argentina/Buenos_Aires';
$config['natal_gift'] = [
    'preview' => false,
    'random_max' => 12,
    'random_target' => 4,
];

$form = [
    'name' => 'Visitante',
    'year' => 1990,
    'month' => 5,
    'day' => 15,
    'hour' => 14,
    'minute' => 30,
    'time_known' => true,
    'city' => 'Buenos Aires',
    'lat' => -34.6037,
    'lng' => -58.3816,
    'tz_str' => 'America/Argentina/Buenos_Aires',
];

$first = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($first), 'first natal calculation wins');
$assert(in_array('lifetime_first', $first['kinds'] ?? [], true), 'first win includes lifetime_first');
$assert(in_array('month_first', $first['kinds'] ?? [], true), 'first win includes month_first');
$assert(($first['preview'] ?? true) === false, 'first win is not preview');

$second = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($second === null, 'later non-target calculation does not win');

$third = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($third === null, 'third calculation still not the random target');

$fourth = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($fourth), 'random later calculation wins');
$assert(($fourth['kinds'] ?? []) === ['month_random'], 'fourth win is month_random');

$fifth = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($fifth === null, 'after random winner, later calculation does not win');

$state = NatalGiftStore::readState();
$month = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m');
$assert(($state['months'][$month]['calc_count'] ?? 0) === 5, 'real ledger counted five calculations');
$assert(($state['lifetime_first_win_id'] ?? null) === ($first['win_id'] ?? null), 'lifetime first recorded');

$emailOk = NatalGiftStore::saveEmail((string) $first['claim_token'], 'ganadora@example.com');
$assert(($emailOk['ok'] ?? false) === true, 'winner email saved');
$badEmail = NatalGiftStore::saveEmail((string) $first['claim_token'], 'no-es-un-correo');
$assert(($badEmail['ok'] ?? true) === false, 'invalid email rejected');

$beforePreview = NatalGiftStore::readState();
$config['natal_gift']['preview'] = true;
$preview = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($preview) && !empty($preview['preview']), 'preview forces the popup win');
$afterPreview = NatalGiftStore::readState();
$assert(
    ($afterPreview['months'][$month]['calc_count'] ?? null) === ($beforePreview['months'][$month]['calc_count'] ?? null),
    'preview does not increment the real calculation count'
);
$assert(
    ($afterPreview['lifetime_first_win_id'] ?? null) === ($beforePreview['lifetime_first_win_id'] ?? null),
    'preview does not rewrite the real first winner'
);
$previewEmail = NatalGiftStore::saveEmail((string) $preview['claim_token'], 'vista@example.com');
$assert(($previewEmail['ok'] ?? false) === true, 'preview email saved on preview ledger');
$afterPreviewEmail = NatalGiftStore::readState();
$realWin = $afterPreviewEmail['wins'][$first['win_id']] ?? [];
$assert(($realWin['email'] ?? null) === 'ganadora@example.com', 'preview email does not overwrite the real winner');

$brand = PsychologicalReportPdfBranding::settings($config);
$assert(($brand['pdf_footer_label'] ?? '') === 'Astro-lógica', 'future gift PDF footer stays Astro-lógica');

$src = (string) file_get_contents($root . '/app/Support/NatalGiftStore.php')
    . (string) file_get_contents($root . '/app/Controllers/NatalGiftController.php')
    . (string) file_get_contents($root . '/app/Controllers/NatalController.php');
$assert(!str_contains($src, '/natal/report'), 'gift flow does not call natal report API');

NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory(null);
foreach (glob($tmp . '/*') ?: [] as $file) {
    @unlink($file);
}
@rmdir($tmp);

if ($fail > 0) {
    fwrite(STDERR, "smoke-natal-gift: {$fail} failure(s)\n");
    exit(1);
}

echo "smoke-natal-gift: ok\n";
exit(0);
