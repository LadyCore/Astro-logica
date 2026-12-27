<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\NatalGiftStore;

/**
 * After a winner saves an email, generate the English natal report and
 * hand it to Euge with that winner email. Preview and dry-run never call
 * the report API and never send mail.
 *
 * The thanks shown to the visitor is not delivery. After that response,
 * watchUntilSettled keeps checking until the English report is ready and
 * mailed. Later page loads retry unfinished deliveries. A mail failure
 * keeps the saved report and retries the handoff.
 */
final class NatalGiftDelivery
{
    /** @var callable|null */
    private static $generator = null;

    /** @var callable|null */
    private static $mailer = null;

    /**
     * Test hooks. Pass null to restore the real generator or mailer.
     *
     * @param callable|null $generator fn(array $birth, string $winId): array
     * @param callable|null $mailer fn(array $win, string $pdfBytes, bool $dryRun): array
     */
    public static function setHooks(?callable $generator, ?callable $mailer = null): void
    {
        self::$generator = $generator;
        self::$mailer = $mailer;
    }

    /**
     * @param array<string, mixed> $config
     * @return array{ok:bool, skipped:bool, status:string, error:?string}
     */
    public static function afterEmailSaved(array $config, string $claimToken): array
    {
        $claim = NatalGiftStore::findClaim($claimToken);
        if ($claim === null) {
            return ['ok' => false, 'skipped' => true, 'status' => 'missing', 'error' => 'token'];
        }
        if (!empty($claim['preview'])) {
            return ['ok' => true, 'skipped' => true, 'status' => 'preview', 'error' => null];
        }

        return self::deliverWin($config, $claim['win']);
    }

    /**
     * Keep checking this claim until the English report is mailed, dry-run,
     * or the watch window ends. Safe to call after the thanks response.
     *
     * @param array<string, mixed> $config
     * @return array{ok:bool, skipped:bool, status:string, error:?string}
     */
    public static function watchUntilSettled(array $config, string $claimToken): array
    {
        ignore_user_abort(true);
        $watchSeconds = self::setting($config, 'watch_seconds', 720);
        $pollSeconds = self::setting($config, 'poll_seconds', 15);
        @set_time_limit($watchSeconds + 30);

        $deadline = time() + $watchSeconds;
        $reportStartFailures = 0;
        $last = [
            'ok' => false,
            'skipped' => true,
            'status' => 'missing',
            'error' => 'token',
        ];

        while (true) {
            $claim = NatalGiftStore::findClaim($claimToken);
            if ($claim === null) {
                return ['ok' => false, 'skipped' => true, 'status' => 'missing', 'error' => 'token'];
            }
            if (!empty($claim['preview'])) {
                return ['ok' => true, 'skipped' => true, 'status' => 'preview', 'error' => null];
            }

            $win = $claim['win'];
            $delivery = is_array($win['delivery'] ?? null) ? $win['delivery'] : [];
            $status = (string) ($delivery['status'] ?? '');
            if ($status === 'mailed' || $status === 'dry_run') {
                return ['ok' => true, 'skipped' => true, 'status' => $status, 'error' => null];
            }

            $stage = (string) ($delivery['stage'] ?? '');
            $jobId = isset($delivery['job_id']) && is_string($delivery['job_id']) ? $delivery['job_id'] : '';
            $reportPath = NatalGiftStore::reportsDir() . '/' . (string) ($win['id'] ?? '') . '.md';
            $hasReport = is_readable($reportPath) && trim((string) file_get_contents($reportPath)) !== '';

            // A failed start with no job and no saved report should not hammer
            // natal/calculate in a tight loop. Later page loads can try again.
            if ($status === 'failed' && $stage === 'report' && $jobId === '' && !$hasReport) {
                if ($reportStartFailures >= 1) {
                    return $last['status'] === 'missing'
                        ? ['ok' => false, 'skipped' => false, 'status' => 'failed', 'error' => (string) ($delivery['error'] ?? 'report_failed')]
                        : $last;
                }
            }

            $last = self::deliverWin($config, $win);
            if (($last['status'] ?? '') === 'mailed' || ($last['status'] ?? '') === 'dry_run') {
                return $last;
            }
            if (($last['status'] ?? '') === 'failed' && ($last['error'] ?? '') !== null) {
                $fresh = NatalGiftStore::findClaim($claimToken);
                $freshDelivery = is_array($fresh['win']['delivery'] ?? null) ? $fresh['win']['delivery'] : [];
                $freshJob = isset($freshDelivery['job_id']) && is_string($freshDelivery['job_id']) ? $freshDelivery['job_id'] : '';
                $freshStage = (string) ($freshDelivery['stage'] ?? '');
                $freshHasReport = is_readable($reportPath) && trim((string) @file_get_contents($reportPath)) !== '';
                if ($freshStage === 'report' && $freshJob === '' && !$freshHasReport) {
                    $reportStartFailures++;
                }
            }

            if (time() >= $deadline) {
                return $last;
            }
            if ($pollSeconds > 0) {
                sleep($pollSeconds);
            } else {
                usleep(50000);
            }
        }
    }

    /**
     * One throttled pass over unfinished gift deliveries. Page loads call this
     * so a report that finishes after the claim request is still mailed.
     *
     * @param array<string, mixed> $config
     * @return list<array{ok:bool, skipped:bool, status:string, error:?string}>
     */
    public static function retryDue(array $config): array
    {
        $pending = NatalGiftStore::pendingDeliveries();
        if ($pending === []) {
            return [];
        }

        $interval = self::setting($config, 'retry_interval_seconds', 15);
        $stampPath = dirname(NatalGiftStore::outboxDir()) . '/delivery-check.json';
        $lockPath = $stampPath . '.lock';
        $lock = @fopen($lockPath, 'c+');
        if ($lock === false) {
            return [];
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return [];
        }

        try {
            $now = time();
            $last = 0;
            if (is_readable($stampPath)) {
                $decoded = json_decode((string) file_get_contents($stampPath), true);
                if (is_array($decoded)) {
                    $last = (int) ($decoded['last_at'] ?? 0);
                }
            }
            if ($interval > 0 && $last > 0 && ($now - $last) < $interval) {
                return [];
            }
            @file_put_contents($stampPath, json_encode(['last_at' => $now], JSON_UNESCAPED_UNICODE), LOCK_EX);

            $results = [];
            foreach (NatalGiftStore::pendingDeliveries() as $win) {
                $results[] = self::deliverWin($config, $win);
            }
            return $results;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array{ok:bool, skipped:bool, status:string, error:?string}>
     */
    public static function retryPending(array $config): array
    {
        $results = [];
        foreach (NatalGiftStore::pendingDeliveries() as $win) {
            $results[] = self::deliverWin($config, $win);
        }
        return $results;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $win
     * @return array{ok:bool, skipped:bool, status:string, error:?string}
     */
    private static function deliverWin(array $config, array $win): array
    {
        $fresh = self::freshWin($win);
        $winId = (string) ($fresh['id'] ?? '');
        $email = trim((string) ($fresh['email'] ?? ''));
        $birth = is_array($fresh['birth'] ?? null) ? $fresh['birth'] : [];
        if ($winId === '' || $email === '' || !empty($fresh['declined']) || !empty($fresh['preview'])) {
            return ['ok' => false, 'skipped' => true, 'status' => 'skipped', 'error' => 'not_eligible'];
        }

        $delivery = is_array($fresh['delivery'] ?? null) ? $fresh['delivery'] : [];
        if (($delivery['status'] ?? '') === 'mailed') {
            return ['ok' => true, 'skipped' => true, 'status' => 'mailed', 'error' => null];
        }

        $dryRun = self::dryRun($config);
        $attempts = (int) ($delivery['attempts'] ?? 0) + 1;
        $reportPath = NatalGiftStore::reportsDir() . '/' . $winId . '.md';
        $pdfPath = NatalGiftStore::reportsDir() . '/' . $winId . '.pdf';
        $markdown = is_readable($reportPath) ? (string) file_get_contents($reportPath) : '';
        $pdfBytes = is_readable($pdfPath) ? (string) file_get_contents($pdfPath) : '';
        $jobId = isset($delivery['job_id']) && is_string($delivery['job_id']) ? $delivery['job_id'] : null;
        $generatedPdf = null;

        if (trim($markdown) === '') {
            $generated = self::generate($config, $birth, $winId, $delivery, $dryRun);
            if (isset($generated['job_id']) && is_string($generated['job_id']) && $generated['job_id'] !== '') {
                $jobId = $generated['job_id'];
            }
            if (isset($generated['pdf']) && is_string($generated['pdf']) && str_starts_with($generated['pdf'], '%PDF')) {
                $generatedPdf = $generated['pdf'];
            }
            if (!$generated['ok']) {
                self::record($winId, [
                    'status' => 'failed',
                    'stage' => 'report',
                    'error' => $generated['error'],
                    'attempts' => $attempts,
                    'job_id' => $jobId,
                    'updated_at' => time(),
                ]);
                return ['ok' => false, 'skipped' => false, 'status' => 'failed', 'error' => $generated['error']];
            }
            if (($generated['markdown'] ?? null) === null || trim((string) $generated['markdown']) === '') {
                self::record($winId, [
                    'status' => 'generating',
                    'stage' => 'report',
                    'error' => null,
                    'attempts' => $attempts,
                    'job_id' => $jobId,
                    'updated_at' => time(),
                ]);
                return ['ok' => true, 'skipped' => false, 'status' => 'generating', 'error' => null];
            }
            $markdown = (string) $generated['markdown'];
            @file_put_contents($reportPath, $markdown, LOCK_EX);
        }

        if (!str_starts_with($pdfBytes, '%PDF')) {
            $resolved = self::resolvePdf($config, $winId, $jobId, $generatedPdf, $dryRun);
            if (!$resolved['ok'] || !is_string($resolved['pdf']) || !str_starts_with($resolved['pdf'], '%PDF')) {
                self::record($winId, [
                    'status' => 'generating',
                    'stage' => 'pdf',
                    'error' => $resolved['error'],
                    'attempts' => $attempts,
                    'job_id' => $jobId,
                    'report_path' => $reportPath,
                    'updated_at' => time(),
                ]);
                return ['ok' => true, 'skipped' => false, 'status' => 'generating', 'error' => $resolved['error']];
            }
            $pdfBytes = $resolved['pdf'];
            @file_put_contents($pdfPath, $pdfBytes, LOCK_EX);
        }

        $mailWin = self::freshWin($fresh);
        $mailWin['email'] = $email;
        $mailWin['birth'] = $birth;

        $mailed = self::mail($config, $mailWin, $pdfBytes, $dryRun);
        if (!$mailed['ok']) {
            self::record($winId, [
                'status' => 'failed',
                'stage' => 'mail',
                'error' => $mailed['error'],
                'attempts' => $attempts,
                'job_id' => $jobId,
                'report_path' => $reportPath,
                'pdf_path' => $pdfPath,
                'updated_at' => time(),
            ]);
            return ['ok' => false, 'skipped' => false, 'status' => 'failed', 'error' => $mailed['error']];
        }

        self::record($winId, [
            'status' => $dryRun ? 'dry_run' : 'mailed',
            'stage' => 'mail',
            'error' => null,
            'attempts' => $attempts,
            'job_id' => $jobId,
            'report_path' => $reportPath,
            'pdf_path' => $pdfPath,
            'mailed_to' => NatalGiftMailer::TO,
            'updated_at' => time(),
        ]);

        return [
            'ok' => true,
            'skipped' => false,
            'status' => $dryRun ? 'dry_run' : 'mailed',
            'error' => null,
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $birth
     * @param array<string, mixed> $delivery
     * @return array{ok:bool, job_id:?string, markdown:?string, pdf:?string, error:?string}
     */
    private static function generate(array $config, array $birth, string $winId, array $delivery, bool $dryRun): array
    {
        if (self::$generator !== null) {
            $result = (self::$generator)($birth, $winId);
            return is_array($result) ? $result + ['ok' => false, 'job_id' => null, 'markdown' => null, 'pdf' => null, 'error' => 'bad_stub'] : [
                'ok' => false,
                'job_id' => null,
                'markdown' => null,
                'pdf' => null,
                'error' => 'bad_stub',
            ];
        }

        if ($dryRun) {
            return [
                'ok' => true,
                'job_id' => 'dry-run-' . $winId,
                'markdown' => "# Natal psychological report\n\nDry-run English report for " . (string) ($birth['name'] ?? 'winner') . ".\n",
                'pdf' => self::dryRunPdf(),
                'error' => null,
            ];
        }

        $client = new NatalReportClient($config);
        $jobId = isset($delivery['job_id']) && is_string($delivery['job_id']) ? $delivery['job_id'] : '';
        if ($jobId !== '' && !str_starts_with($jobId, 'dry-run-')) {
            $polled = $client->poll($jobId);
            if (!$polled['ok']) {
                return $polled;
            }
            return $polled;
        }

        return $client->start($birth, 'natal-gift-' . $winId);
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $win
     * @return array{ok:bool, error:?string}
     */
    private static function mail(array $config, array $win, string $pdfBytes, bool $dryRun): array
    {
        if (self::$mailer !== null) {
            $result = (self::$mailer)($win, $pdfBytes, $dryRun);
            return is_array($result)
                ? ['ok' => !empty($result['ok']), 'error' => isset($result['error']) ? (string) $result['error'] : null]
                : ['ok' => false, 'error' => 'bad_stub'];
        }

        $sent = (new NatalGiftMailer($config))->sendHandoff($win, $pdfBytes, $dryRun);
        return ['ok' => !empty($sent['ok']), 'error' => $sent['error'] ?? null];
    }

    /**
     * @param array<string, mixed> $config
     * @return array{ok:bool, pdf:?string, error:?string}
     */
    private static function resolvePdf(array $config, string $winId, ?string $jobId, ?string $generatedPdf, bool $dryRun): array
    {
        if (is_string($generatedPdf) && str_starts_with($generatedPdf, '%PDF')) {
            return ['ok' => true, 'pdf' => $generatedPdf, 'error' => null];
        }
        if ($dryRun || self::$generator !== null) {
            return ['ok' => true, 'pdf' => self::dryRunPdf(), 'error' => null];
        }
        $jobId = is_string($jobId) ? trim($jobId) : '';
        if ($jobId === '' || str_starts_with($jobId, 'dry-run-') || str_starts_with($jobId, 'stub-')) {
            return ['ok' => false, 'pdf' => null, 'error' => 'pdf_job_missing'];
        }

        return (new NatalReportClient($config))->downloadPdf($jobId);
    }

    private static function dryRunPdf(): string
    {
        return "%PDF-1.1\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>endobj\ntrailer<< /Root 1 0 R >>\n%%EOF\n";
    }

    /**
     * @param array<string, mixed> $win
     * @return array<string, mixed>
     */
    private static function freshWin(array $win): array
    {
        $token = (string) ($win['claim_token'] ?? '');
        if ($token === '') {
            return $win;
        }
        $claim = NatalGiftStore::findClaim($token);
        return is_array($claim['win'] ?? null) ? $claim['win'] : $win;
    }

    /**
     * @param array<string, mixed> $delivery
     */
    private static function record(string $winId, array $delivery): void
    {
        NatalGiftStore::recordDelivery($winId, $delivery);
    }

    /** @param array<string, mixed> $config */
    private static function dryRun(array $config): bool
    {
        $gift = is_array($config['natal_gift'] ?? null) ? $config['natal_gift'] : [];
        return !empty($gift['delivery_dry_run']);
    }

    /** @param array<string, mixed> $config */
    private static function setting(array $config, string $key, int $default): int
    {
        $gift = is_array($config['natal_gift'] ?? null) ? $config['natal_gift'] : [];
        if (!array_key_exists($key, $gift)) {
            return $default;
        }
        return max(0, (int) $gift[$key]);
    }
}
