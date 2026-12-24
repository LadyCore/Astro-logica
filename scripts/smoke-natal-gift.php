#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: natal gift winner selection, preview isolation, email capture,
 * and decline/release of an unsaved prize.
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

// Decline without email releases the prize for the next eligible calculation.
NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory($tmp);
$config['natal_gift']['preview'] = false;
$releaseFirst = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($releaseFirst), 'release path starts with the first winner');
$declinedFirst = NatalGiftStore::decline((string) $releaseFirst['claim_token']);
$assert(($declinedFirst['ok'] ?? false) === true && ($declinedFirst['released'] ?? false) === true, 'declining the first win without email releases it');
$afterDeclineFirst = NatalGiftStore::readState();
$assert(array_key_exists('lifetime_first_win_id', $afterDeclineFirst) && $afterDeclineFirst['lifetime_first_win_id'] === null, 'declined lifetime first is no longer the winner');
$assert(array_key_exists('first_win_id', $afterDeclineFirst['months'][$month] ?? []) && $afterDeclineFirst['months'][$month]['first_win_id'] === null, 'declined month first is no longer the winner');
$declinedWinRow = $afterDeclineFirst['wins'][$releaseFirst['win_id']] ?? [];
$assert(!empty($declinedWinRow['declined']), 'declined first winner is marked declined');
$assert(($declinedWinRow['email'] ?? null) === null, 'declined first winner has no email');
$nextAfterDecline = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($nextAfterDecline), 'next calculation can win after the first winner declines');
$assert(in_array('lifetime_first', $nextAfterDecline['kinds'] ?? [], true), 'released lifetime first goes to the next calculation');
$assert(in_array('month_first', $nextAfterDecline['kinds'] ?? [], true), 'released month first goes to the next calculation');
$assert(($nextAfterDecline['win_id'] ?? null) !== ($releaseFirst['win_id'] ?? null), 'the declined person is not kept as the winner');
$savedAfterRelease = NatalGiftStore::saveEmail((string) $nextAfterDecline['claim_token'], 'siguiente@example.com');
$assert(($savedAfterRelease['ok'] ?? false) === true, 'the next winner can save an email');
$keepWithEmail = NatalGiftStore::decline((string) $nextAfterDecline['claim_token']);
$assert(($keepWithEmail['ok'] ?? false) === true && ($keepWithEmail['released'] ?? true) === false, 'decline after a saved email does not release the prize');
$keptState = NatalGiftStore::readState();
$assert(($keptState['lifetime_first_win_id'] ?? null) === ($nextAfterDecline['win_id'] ?? null), 'saved email keeps the lifetime first winner');
$assert(($keptState['months'][$month]['first_win_id'] ?? null) === ($nextAfterDecline['win_id'] ?? null), 'saved email keeps the month first winner');

NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
$randomWin = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($randomWin) && ($randomWin['kinds'] ?? []) === ['month_random'], 'later calculation can take the random gift before a decline');
$declinedRandom = NatalGiftStore::decline((string) $randomWin['claim_token']);
$assert(($declinedRandom['ok'] ?? false) === true && ($declinedRandom['released'] ?? false) === true, 'declining the random win without email releases it');
$afterRandomDecline = NatalGiftStore::readState();
$assert(array_key_exists('random_win_id', $afterRandomDecline['months'][$month] ?? []) && $afterRandomDecline['months'][$month]['random_win_id'] === null, 'declined random winner is not kept');
$assert(empty($afterRandomDecline['months'][$month]['random_locked']), 'declined random gift reopens');
NatalGiftStore::setRng(static fn (int $min, int $max): int => $max);
$afterRandomLose = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($afterRandomLose === null, 'after a random decline the next calculation still has the even chance and can lose');
NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
$afterRandomWin = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($afterRandomWin) && ($afterRandomWin['kinds'] ?? []) === ['month_random'], 'a later calculation can still take the reopened random gift');
$assert(($afterRandomWin['win_id'] ?? null) !== ($randomWin['win_id'] ?? null), 'reopened random gift is not given back to the declined winner');

// Preview decline must not change the real ledger. The next preview calc can still win.
$realBeforePreviewDecline = NatalGiftStore::readState();
$config['natal_gift']['preview'] = true;
$previewDeclineWin = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($previewDeclineWin) && !empty($previewDeclineWin['preview']), 'preview still opens a claim for decline');
$previewDeclined = NatalGiftStore::decline((string) $previewDeclineWin['claim_token']);
$assert(($previewDeclined['ok'] ?? false) === true, 'preview decline succeeds');
$realAfterPreviewDecline = NatalGiftStore::readState();
$assert(
    ($realAfterPreviewDecline['lifetime_first_win_id'] ?? null) === ($realBeforePreviewDecline['lifetime_first_win_id'] ?? null),
    'preview decline does not change the real lifetime winner'
);
$assert(
    ($realAfterPreviewDecline['months'][$month]['first_win_id'] ?? null) === ($realBeforePreviewDecline['months'][$month]['first_win_id'] ?? null),
    'preview decline does not change the real month first winner'
);
$assert(
    ($realAfterPreviewDecline['months'][$month]['random_win_id'] ?? null) === ($realBeforePreviewDecline['months'][$month]['random_win_id'] ?? null),
    'preview decline does not change the real random winner'
);
$assert(
    ($realAfterPreviewDecline['months'][$month]['calc_count'] ?? null) === ($realBeforePreviewDecline['months'][$month]['calc_count'] ?? null),
    'preview decline does not change the real calculation count'
);
$previewAgain = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($previewAgain) && !empty($previewAgain['preview']), 'next preview calculation can still show the popup');

$brand = PsychologicalReportPdfBranding::settings($config);
$assert(($brand['pdf_footer_label'] ?? '') === 'Astro-lógica', 'future gift PDF footer stays Astro-lógica');

$src = (string) file_get_contents($root . '/app/Support/NatalGiftStore.php')
    . (string) file_get_contents($root . '/app/Controllers/NatalGiftController.php')
    . (string) file_get_contents($root . '/app/Controllers/NatalController.php');
$assert(!str_contains($src, '/natal/report'), 'gift flow does not call natal report API');
$assert(!str_contains($src, 'RANDOM_MAX'), 'gift selection has no capped random index');
$assert(!str_contains($src, 'Reservoir sampling'), 'gift selection does not replace a shown random winner');
$popupJs = (string) file_get_contents($root . '/public/assets/js/natal-gift.js');
$popupView = (string) file_get_contents($root . '/app/Views/partials/natal-gift-popup.php');
$assert(!str_contains($popupJs, 'window.confirm') && !str_contains($popupJs, 'confirm('), 'decline uses a page popup, not a browser confirm');
$assert(str_contains($popupView, 'natal-gift-confirm-root'), 'second confirmation popup is on the page');
$es = (string) file_get_contents($root . '/config/lang/es.php');
$assert(str_contains($es, '¿Estás seguro de que querés perder tu premio?'), 'Spanish confirm copy uses seguro and voseo');
$assert(!str_contains($es, 'Estás segura'), 'Spanish confirm copy is not gendered as segura');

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
