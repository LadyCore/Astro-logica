#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: natal gift winner selection, preview isolation, email capture,
 * decline/release of an unsaved prize, the report-credit gate, and delivery
 * that keeps checking until a finished report PDF is mailed to Euge with the
 * winner email. Does not call FreeAstroAPI and does not spend report credits.
 *
 * Usage: php scripts/smoke-natal-gift.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap/app.php';

use App\Services\NatalGiftDelivery;
use App\Services\NatalGiftMailer;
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
$allowCredits = static function (int $remaining = 50): void {
    NatalGiftStore::setCreditChecker(static fn (array $config): int => $remaining);
};
$allowCredits();

$config = require $root . '/config/app.php';
$config['timezone'] = 'America/Argentina/Buenos_Aires';
$config['natal_gift'] = [
    'preview' => false,
    'poll_seconds' => 0,
    'watch_seconds' => 2,
    'retry_interval_seconds' => 0,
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
$allowCredits();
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
$allowCredits();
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

$natalController = (string) file_get_contents($root . '/app/Controllers/NatalController.php');
$assert(!str_contains($natalController, 'NatalReportClient'), 'chart calculation does not start a natal report');
$assert(!str_contains($natalController, 'psychological_report'), 'chart calculation does not request a psychological report');
$assert(str_contains($natalController, 'considerSuccessfulNatal'), 'chart calculation still asks the gift store after a successful wheel');
$giftStoreSrc = (string) file_get_contents($root . '/app/Support/NatalGiftStore.php');
$assert(str_contains($giftStoreSrc, 'remainingReportCredits'), 'gift award checks remaining report credits');
$reportClientSrc = (string) file_get_contents($root . '/app/Services/NatalReportClient.php');
$assert(str_contains($reportClientSrc, '/api/v1/natal/report-credits'), 'credit check uses the FreeAstroAPI report-credits GET');
$assert(str_contains($reportClientSrc, "request('GET', \$this->creditsPath()"), 'credit check is a GET, not a natal calculate POST');

// Delivery dry run: stubbed report and outbox mail. No /natal/report call.
$config['natal_gift']['preview'] = false;
$config['natal_gift']['delivery_dry_run'] = true;
NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory($tmp);
$allowCredits();
NatalGiftDelivery::setHooks(null, null);
$deliveryWin = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($deliveryWin), 'delivery path starts with a real winner');
$deliverySave = NatalGiftStore::saveEmail((string) $deliveryWin['claim_token'], 'ganadora@example.com');
$assert(($deliverySave['ok'] ?? false) === true, 'delivery winner email saved');
$generatorCalls = 0;
NatalGiftDelivery::setHooks(static function (array $birth, string $winId) use (&$generatorCalls): array {
    $generatorCalls++;
    return [
        'ok' => true,
        'job_id' => 'stub-' . $winId,
        'markdown' => "# Stub natal report\n\nEnglish reading for " . (string) ($birth['name'] ?? '') . ".\n",
        'error' => null,
    ];
});
$delivered = NatalGiftDelivery::afterEmailSaved($config, (string) $deliveryWin['claim_token']);
$assert(($delivered['ok'] ?? false) === true && ($delivered['status'] ?? '') === 'dry_run', 'dry-run delivery completes without sending mail');
$assert($generatorCalls === 1, 'dry-run delivery uses the stub generator');
$deliveryState = NatalGiftStore::readState();
$deliveryRow = $deliveryState['wins'][$deliveryWin['win_id']] ?? [];
$assert(($deliveryRow['email'] ?? null) === 'ganadora@example.com', 'delivery keeps the winner email');
$assert(is_array($deliveryRow['birth'] ?? null) && ($deliveryRow['birth']['city'] ?? '') === 'Buenos Aires', 'delivery keeps the stored birth data');
$assert(($deliveryRow['delivery']['mailed_to'] ?? null) === NatalGiftMailer::TO, 'handoff is addressed to Euge');
$outboxFiles = glob($tmp . '/outbox/*.json') ?: [];
$assert($outboxFiles !== [], 'dry-run handoff is written to the local outbox');
$outbox = json_decode((string) file_get_contents($outboxFiles[0]), true);
$assert(is_array($outbox) && ($outbox['to'] ?? '') === 'astro.logica.uge@gmail.com', 'outbox recipient is Euge');
$assert(is_array($outbox) && str_contains((string) ($outbox['body'] ?? ''), 'Winner email: ganadora@example.com'), 'handoff includes the winner email');
$assert(is_array($outbox) && !str_contains((string) ($outbox['body'] ?? ''), 'Stub natal report'), 'handoff is not markdown-only report text');
$assert(is_array($outbox) && ($outbox['attachment_type'] ?? '') === 'application/pdf', 'handoff attachment type is PDF');
$assert(is_array($outbox) && is_readable((string) ($outbox['attachment_path'] ?? '')), 'handoff PDF is stored with the outbox');
$assert(is_array($outbox) && str_starts_with((string) file_get_contents((string) $outbox['attachment_path']), '%PDF'), 'handoff attachment is a PDF');
$assert(is_readable($tmp . '/reports/' . $deliveryWin['win_id'] . '.pdf'), 'delivery keeps the report PDF');
$assert(is_array($outbox) && ($outbox['to'] ?? '') !== 'ganadora@example.com', 'handoff is not addressed to the winner');
$mime = (new NatalGiftMailer($config))->mimeParts((new NatalGiftMailer($config))->buildMessage(
    ['id' => (string) $deliveryWin['win_id'], 'email' => 'ganadora@example.com', 'birth' => $form],
    (string) file_get_contents((string) $outbox['attachment_path'])
));
$assert(str_contains($mime['body'], 'Content-Type: application/pdf'), 'MIME handoff attaches the PDF');
$assert(str_contains($mime['body'], 'Winner email: ganadora@example.com'), 'MIME handoff shows the winner email');
$assert(!str_contains($mime['body'], 'Stub natal report'), 'MIME handoff does not send the markdown report');

$mailFailWin = NatalGiftStore::considerSuccessfulNatal($config, $form);
// First later calculation may lose; force a later winner only if needed.
if (!is_array($mailFailWin)) {
    NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
    $mailFailWin = NatalGiftStore::considerSuccessfulNatal($config, $form);
}
$assert(is_array($mailFailWin), 'mail-failure path has a winner');
NatalGiftStore::saveEmail((string) $mailFailWin['claim_token'], 'otra@example.com');
NatalGiftDelivery::setHooks(
    static fn (array $birth, string $winId): array => [
        'ok' => true,
        'job_id' => 'stub-mail-' . $winId,
        'markdown' => "# Kept report\n",
        'error' => null,
    ],
    static fn (array $win, string $pdfBytes, bool $dryRun): array => ['ok' => false, 'error' => 'mail_failed'],
);
$mailFailed = NatalGiftDelivery::afterEmailSaved($config, (string) $mailFailWin['claim_token']);
$assert(($mailFailed['ok'] ?? true) === false && ($mailFailed['status'] ?? '') === 'failed', 'mail failure is recorded');
$afterMailFail = NatalGiftStore::readState();
$failedRow = $afterMailFail['wins'][$mailFailWin['win_id']] ?? [];
$assert(($failedRow['email'] ?? null) === 'otra@example.com', 'mail failure keeps the saved email');
$assert(is_array($failedRow['birth'] ?? null), 'mail failure keeps the birth data');
$assert(($failedRow['delivery']['status'] ?? '') === 'failed', 'mail failure stays retryable');
$assert(is_readable($tmp . '/reports/' . $mailFailWin['win_id'] . '.md'), 'mail failure keeps the generated report');
$assert(is_readable($tmp . '/reports/' . $mailFailWin['win_id'] . '.pdf'), 'mail failure keeps the generated PDF');
$assert(str_starts_with((string) file_get_contents($tmp . '/reports/' . $mailFailWin['win_id'] . '.pdf'), '%PDF'), 'kept report file is a PDF');

$mailRetryGeneratorCalls = 0;
NatalGiftDelivery::setHooks(
    static function (array $birth, string $winId) use (&$mailRetryGeneratorCalls): array {
        $mailRetryGeneratorCalls++;
        return [
            'ok' => false,
            'job_id' => null,
            'markdown' => null,
            'error' => 'mail_retry_must_not_regenerate',
        ];
    },
);
$retriedMail = NatalGiftDelivery::retryDue($config);
$assert($mailRetryGeneratorCalls === 0, 'mail retry does not generate the report again');
$assert($retriedMail !== [] && ($retriedMail[0]['status'] ?? '') === 'dry_run', 'mail retry completes the pending handoff');
$afterMailRetry = NatalGiftStore::readState();
$retriedRow = $afterMailRetry['wins'][$mailFailWin['win_id']] ?? [];
$assert(($retriedRow['delivery']['status'] ?? '') === 'dry_run', 'successful mail retry is no longer pending');
$assert(is_readable($tmp . '/reports/' . $mailFailWin['win_id'] . '.md'), 'successful mail retry still keeps the report');
$retryOutbox = glob($tmp . '/outbox/*.json') ?: [];
$foundRetryHandoff = false;
foreach ($retryOutbox as $outboxFile) {
    $payload = json_decode((string) file_get_contents($outboxFile), true);
    if (!is_array($payload)) {
        continue;
    }
    $pdfPath = (string) ($payload['attachment_path'] ?? '');
    if (($payload['to'] ?? '') === 'astro.logica.uge@gmail.com'
        && str_contains((string) ($payload['body'] ?? ''), 'Winner email: otra@example.com')
        && !str_contains((string) ($payload['body'] ?? ''), 'Kept report')
        && ($payload['attachment_type'] ?? '') === 'application/pdf'
        && is_readable($pdfPath)
        && str_starts_with((string) file_get_contents($pdfPath), '%PDF')
    ) {
        $foundRetryHandoff = true;
        break;
    }
}
$assert($foundRetryHandoff, 'retried handoff goes to Euge with the winner email and saved PDF');

// A report that is still generating at claim time is checked again, then mailed.
NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory($tmp);
$allowCredits();
$config['natal_gift']['preview'] = false;
$config['natal_gift']['delivery_dry_run'] = true;
$delayedWin = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($delayedWin), 'delayed report path starts with a winner');
NatalGiftStore::saveEmail((string) $delayedWin['claim_token'], 'demorada@example.com');
foreach (glob($tmp . '/outbox/*.json') ?: [] as $oldOutbox) {
    @unlink($oldOutbox);
}
$delayedCalls = 0;
NatalGiftDelivery::setHooks(static function (array $birth, string $winId) use (&$delayedCalls): array {
    $delayedCalls++;
    if ($delayedCalls === 1) {
        return [
            'ok' => true,
            'job_id' => 'stub-delayed-' . $winId,
            'markdown' => null,
            'error' => null,
        ];
    }
    return [
        'ok' => true,
        'job_id' => 'stub-delayed-' . $winId,
        'markdown' => "# Delayed English report\n\nReady after the claim.\n",
        'error' => null,
    ];
});
$firstDelayed = NatalGiftDelivery::afterEmailSaved($config, (string) $delayedWin['claim_token']);
$assert(($firstDelayed['status'] ?? '') === 'generating', 'claim can finish while the English report is still generating');
$assert($delayedCalls === 1, 'the first delivery attempt starts or polls once');
$assert((glob($tmp . '/outbox/*.json') ?: []) === [], 'thanks-time generating status does not mail yet');
$watched = NatalGiftDelivery::watchUntilSettled($config, (string) $delayedWin['claim_token']);
$assert(($watched['ok'] ?? false) === true && ($watched['status'] ?? '') === 'dry_run', 'watch keeps checking until the delayed report is mailed');
$assert($delayedCalls === 2, 'watch polls the unfinished report instead of treating thanks as delivery');
$delayedState = NatalGiftStore::readState();
$delayedRow = $delayedState['wins'][$delayedWin['win_id']] ?? [];
$assert(($delayedRow['delivery']['status'] ?? '') === 'dry_run', 'delayed report is marked delivered only after mail');
$assert(($delayedRow['delivery']['mailed_to'] ?? null) === NatalGiftMailer::TO, 'delayed report is addressed to Euge');
$assert(($delayedRow['email'] ?? null) === 'demorada@example.com', 'delayed delivery keeps the winner email');
$delayedOutboxFiles = glob($tmp . '/outbox/*.json') ?: [];
$assert($delayedOutboxFiles !== [], 'delayed report writes the handoff after it is ready');
$delayedOutbox = null;
foreach ($delayedOutboxFiles as $outboxFile) {
    $payload = json_decode((string) file_get_contents($outboxFile), true);
    if (is_array($payload) && str_contains((string) ($payload['body'] ?? ''), 'demorada@example.com')) {
        $delayedOutbox = $payload;
        break;
    }
}
$assert(is_array($delayedOutbox) && ($delayedOutbox['to'] ?? '') === 'astro.logica.uge@gmail.com', 'delayed handoff recipient is Euge');
$assert(is_array($delayedOutbox) && str_contains((string) ($delayedOutbox['body'] ?? ''), 'Winner email: demorada@example.com'), 'delayed handoff shows the winner email');
$assert(is_array($delayedOutbox) && !str_contains((string) ($delayedOutbox['body'] ?? ''), 'Delayed English report'), 'delayed handoff is not markdown-only report text');
$assert(is_array($delayedOutbox) && ($delayedOutbox['attachment_type'] ?? '') === 'application/pdf', 'delayed handoff attaches a PDF');
$assert(is_array($delayedOutbox) && is_readable((string) ($delayedOutbox['attachment_path'] ?? '')) && str_starts_with((string) file_get_contents((string) $delayedOutbox['attachment_path']), '%PDF'), 'delayed handoff PDF is present');
$assert(is_array($delayedOutbox) && ($delayedOutbox['to'] ?? '') !== 'demorada@example.com', 'delayed handoff is not addressed to the winner');

$claimController = (string) file_get_contents($root . '/app/Controllers/NatalGiftController.php');
$thanksAt = strpos($claimController, "gift.thanks");
$watchAt = strpos($claimController, 'watchUntilSettled');
$assert($thanksAt !== false && $watchAt !== false && $thanksAt < $watchAt, 'claim returns thanks before it keeps checking the report');
$indexSrc = (string) file_get_contents($root . '/public/index.php');
$assert(str_contains($indexSrc, 'NatalGiftDelivery::retryDue'), 'later page loads retry unfinished gift delivery');
$deliverySrc = (string) file_get_contents($root . '/app/Services/NatalGiftDelivery.php');
$assert(str_contains($deliverySrc, 'watchUntilSettled'), 'delivery keeps checking until the report is ready');
$assert(str_contains($reportClientSrc, "request('GET'"), 'an existing report job is polled with GET');
$assert(str_contains($reportClientSrc, 'function downloadPdf'), 'completed jobs download the FreeAstroAPI PDF');
$assert(str_contains($reportClientSrc, 'include_chart_in_pdf'), 'report generation asks for the natal wheel in the PDF');
$assert(str_contains($reportClientSrc, 'pdfDownloadUrl'), 'PDF download uses the branded FreeAstroAPI PDF URL');

$config['natal_gift']['preview'] = true;
$previewDelivery = NatalGiftStore::considerSuccessfulNatal($config, $form);
NatalGiftStore::saveEmail((string) $previewDelivery['claim_token'], 'vista@example.com');
$previewGeneratorCalls = 0;
NatalGiftDelivery::setHooks(static function () use (&$previewGeneratorCalls): array {
    $previewGeneratorCalls++;
    return ['ok' => false, 'job_id' => null, 'markdown' => null, 'error' => 'preview_must_not_generate'];
});
$previewHandoff = NatalGiftDelivery::afterEmailSaved($config, (string) $previewDelivery['claim_token']);
$assert(($previewHandoff['skipped'] ?? false) === true && ($previewHandoff['status'] ?? '') === 'preview', 'preview email does not start delivery');
$assert($previewGeneratorCalls === 0, 'preview email does not generate a report');
NatalGiftDelivery::setHooks(null, null);

$es = (string) file_get_contents($root . '/config/lang/es.php');
$assert(str_contains($es, 'Dejanos tu correo: te enviamos el PDF más adelante.'), 'popup still promises the PDF by email');
$assert(str_contains($es, 'Gracias. Guardamos tu correo para enviarte la lectura natal.'), 'thanks copy still says the site will send the reading');
$src = (string) file_get_contents($root . '/app/Support/NatalGiftStore.php')
    . (string) file_get_contents($root . '/app/Controllers/NatalGiftController.php')
    . $natalController;
$assert(!str_contains($src, 'RANDOM_MAX'), 'gift selection has no capped random index');
$assert(!str_contains($src, 'Reservoir sampling'), 'gift selection does not replace a shown random winner');
$popupJs = (string) file_get_contents($root . '/public/assets/js/natal-gift.js');
$popupView = (string) file_get_contents($root . '/app/Views/partials/natal-gift-popup.php');
$assert(!str_contains($popupJs, 'window.confirm') && !str_contains($popupJs, 'confirm('), 'decline uses a page popup, not a browser confirm');
$assert(str_contains($popupJs, 'confirmYes.addEventListener("click", declineGift)'), 'Sí declines the gift and closes the popups');
$assert(str_contains($popupJs, 'confirmNo.addEventListener("click", showEmailPopup)'), 'No returns to the email popup');
$assert(str_contains($popupJs, '/carta-astral/regalo-declinar'), 'Sí posts the decline that releases an unsaved win');
$assert(str_contains($popupView, 'natal-gift-confirm-root'), 'second confirmation popup is on the page');
$assert(str_contains($es, '¿Estás seguro de que querés perder tu premio?'), 'Spanish confirm copy uses seguro and voseo');
$assert(!str_contains($es, 'Estás segura'), 'Spanish confirm copy is not gendered as segura');

// No report credit: count the calculation, do not lock a win, do not show the popup.
NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory($tmp);
$config['natal_gift']['preview'] = false;
NatalGiftStore::setCreditChecker(static fn (array $config): int => 0);
$noCreditFirst = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($noCreditFirst === null, 'no report credit does not award the first gift');
$noCreditState = NatalGiftStore::readState();
$assert(($noCreditState['lifetime_first_win_id'] ?? null) === null, 'no report credit does not lock the lifetime first win');
$assert(($noCreditState['months'][$month]['first_win_id'] ?? null) === null, 'no report credit does not lock the month first win');
$assert(($noCreditState['months'][$month]['calc_count'] ?? 0) === 1, 'no report credit still counts the natal calculation');
$assert(($noCreditState['wins'] ?? []) === [], 'no report credit does not record a gift win');

NatalGiftStore::setCreditChecker(static fn (array $config): ?int => null);
$failedCredit = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($failedCredit === null, 'a failed credit check does not award the gift');
$failedCreditState = NatalGiftStore::readState();
$assert(($failedCreditState['lifetime_first_win_id'] ?? null) === null, 'a failed credit check does not lock a gift win');
$assert(($failedCreditState['months'][$month]['calc_count'] ?? 0) === 2, 'a failed credit check still counts the natal calculation');

$allowCredits(1);
$creditReturned = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($creditReturned), 'the first gift can still be awarded after a credit is available');
$assert(in_array('month_first', $creditReturned['kinds'] ?? [], true), 'returned credit still uses the month-first rule');

NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
$oneCreditRandom = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($oneCreditRandom) && ($oneCreditRandom['kinds'] ?? []) === ['month_random'], 'one remaining credit can still award the later monthly gift');
$oneCreditState = NatalGiftStore::readState();
$assert(($oneCreditState['months'][$month]['random_win_id'] ?? null) === ($oneCreditRandom['win_id'] ?? null), 'one remaining credit can lock the random gift');

NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory($tmp);
$allowCredits(2);
$config['natal_gift']['preview'] = false;
$twoCreditFirst = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($twoCreditFirst), 'two remaining credits can award the first gift');
NatalGiftStore::setRng(static fn (int $min, int $max): int => $min);
$twoCreditRandom = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($twoCreditRandom) && ($twoCreditRandom['kinds'] ?? []) === ['month_random'], 'two available credits can award the later monthly gift');

NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory($tmp);
NatalGiftStore::setCreditChecker(static fn (array $config): int => 0);
$config['natal_gift']['preview'] = true;
$previewNoCredit = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert($previewNoCredit === null, 'preview popup stays hidden when no report credit is available');
$allowCredits();
$previewWithCredit = NatalGiftStore::considerSuccessfulNatal($config, $form);
$assert(is_array($previewWithCredit) && !empty($previewWithCredit['preview']), 'preview popup can show when a report credit is available');

NatalGiftStore::resetForTests();
NatalGiftStore::setDirectory(null);
$wipe = static function (string $dir) use (&$wipe): void {
    foreach (glob($dir . '/*') ?: [] as $path) {
        if (is_dir($path)) {
            $wipe($path);
            @rmdir($path);
            continue;
        }
        @unlink($path);
    }
};
$wipe($tmp);
@rmdir($tmp);

if ($fail > 0) {
    fwrite(STDERR, "smoke-natal-gift: {$fail} failure(s)\n");
    exit(1);
}

echo "smoke-natal-gift: ok\n";
exit(0);
