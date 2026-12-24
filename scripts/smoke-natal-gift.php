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

$month = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m');

$first = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($first), 'first natal calculation wins');
$assert(in_array('lifetime_first', $first['kinds'] ?? [], true), 'first win includes lifetime_first');
$assert(in_array('month_first', $first['kinds'] ?? [], true), 'first win includes month_first');
$assert(($first['preview'] ?? true) === false, 'first win is not preview');

$stateAfterFirst = NatalGiftStore::readState();
$assert(($stateAfterFirst['months'][$month]['random_win_id'] ?? null) === null, 'one calculation does not award the random gift');

// First later calculation must not win automatically.
NatalGiftStore::setRng(static fn (int $min, int $max): int => $max);
$second = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($second === null, 'first later calculation does not win automatically');
$stateAfterSecond = NatalGiftStore::readState();
$assert(($stateAfterSecond['months'][$month]['random_win_id'] ?? null) === null, 'random gift stays open after a losing later calculation');

// A later calculation can still win, including after earlier later misses.
NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
$third = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($third), 'a later calculation can win the random gift');
$assert(($third['kinds'] ?? []) === ['month_random'], 'third win is month_random');

// Once the popup winner is chosen, nobody replaces them.
NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
$fourth = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($fourth === null, 'later calculation does not replace the random winner');
$state = NatalGiftStore::readState();
$assert(($state['months'][$month]['calc_count'] ?? 0) === 4, 'real ledger counted four calculations');
$assert(($state['months'][$month]['random_win_id'] ?? null) === ($third['win_id'] ?? null), 'random winner stays the calculation that first won');
$assert(($state['lifetime_first_win_id'] ?? null) === ($first['win_id'] ?? null), 'lifetime first recorded');

$randomWins = 0;
foreach (($state['wins'] ?? []) as $row) {
    if (is_array($row) && in_array('month_random', $row['kinds'] ?? [], true)) {
        $randomWins++;
    }
}
$assert($randomWins === 1, 'only one later calculation is recorded as the monthly random winner');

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
$assert(
    ($afterPreview['months'][$month]['random_win_id'] ?? null) === ($beforePreview['months'][$month]['random_win_id'] ?? null),
    'preview does not replace the real random winner'
);
$previewEmail = NatalGiftStore::saveEmail((string) $preview['claim_token'], 'vista@example.com');
$assert(($previewEmail['ok'] ?? false) === true, 'preview email saved on preview ledger');
$afterPreviewEmail = NatalGiftStore::readState();
$realWin = $afterPreviewEmail['wins'][$first['win_id']] ?? [];
$assert(($realWin['email'] ?? null) === 'ganadora@example.com', 'preview email does not overwrite the real winner');

// Fresh ledger: a calculation after the 12th can still take the random gift.
NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory($tmp);
$config['natal_gift']['preview'] = false;
NatalGiftStore::considerSuccessfulNatal($config, $form); // lifetime + month first
NatalGiftStore::setRng(static fn (int $min, int $max): int => $max); // lose until the late calc
$lateWinner = null;
for ($i = 2; $i <= 15; $i++) {
    if ($i === 15) {
        NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
    }
    $result = NatalGiftStore::considerSuccessfulNatal($config, $form);
    if ($i < 15) {
        $assert($result === null, "calculation {$i} does not win while the random draw loses");
    } else {
        $lateWinner = $result;
    }
}
$assert(is_array($lateWinner), 'fifteenth calculation can win');
$assert(($lateWinner['kinds'] ?? []) === ['month_random'], 'fifteenth win is month_random');
$lateState = NatalGiftStore::readState();
$assert(($lateState['months'][$month]['calc_count'] ?? 0) === 15, 'ledger counted fifteen calculations');
$assert(($lateState['months'][$month]['random_win_id'] ?? null) === ($lateWinner['win_id'] ?? null), 'random winner can be a calculation after the twelfth');

$afterLate = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($afterLate === null, 'calculation after the locked random winner does not win');
$lateStateAfter = NatalGiftStore::readState();
$assert(($lateStateAfter['months'][$month]['random_win_id'] ?? null) === ($lateWinner['win_id'] ?? null), 'late random winner is not replaced');

$brand = PsychologicalReportPdfBranding::settings($config);
$assert(($brand['pdf_footer_label'] ?? '') === 'Astro-lógica', 'future gift PDF footer stays Astro-lógica');

$src = (string) file_get_contents($root . '/app/Support/NatalGiftStore.php')
    . (string) file_get_contents($root . '/app/Controllers/NatalGiftController.php')
    . (string) file_get_contents($root . '/app/Controllers/NatalController.php');
$assert(!str_contains($src, '/natal/report'), 'gift flow does not call natal report API');
$assert(!str_contains($src, 'RANDOM_MAX'), 'gift selection has no capped random index');
$assert(!str_contains($src, 'Reservoir sampling'), 'gift selection does not replace a shown random winner');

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
