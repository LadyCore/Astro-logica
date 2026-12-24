<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\NatalGiftStore;

/**
 * After a winner saves an email, generate the English natal report and
 * hand it to Euge with that winner email. Preview and dry-run never call
 * the report API and never send mail.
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
     * @param callable|null $mailer fn(array $win, string $markdown, bool $dryRun): array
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
        $winId = (string) ($win['id'] ?? '');
        $email = trim((string) ($win['email'] ?? ''));
        $birth = is_array($win['birth'] ?? null) ? $win['birth'] : [];
        if ($winId === '' || $email === '' || !empty($win['declined']) || !empty($win['preview'])) {
            return ['ok' => false, 'skipped' => true, 'status' => 'skipped', 'error' => 'not_eligible'];
        }

        $delivery = is_array($win['delivery'] ?? null) ? $win['delivery'] : [];
        if (($delivery['status'] ?? '') === 'mailed') {
            return ['ok' => true, 'skipped' => true, 'status' => 'mailed', 'error' => null];
        }

        $dryRun = self::dryRun($config);
        $attempts = (int) ($delivery['attempts'] ?? 0) + 1;
        $reportPath = NatalGiftStore::reportsDir() . '/' . $winId . '.md';
        $markdown = is_readable($reportPath) ? (string) file_get_contents($reportPath) : '';

        if (trim($markdown) === '') {
            $generated = self::generate($config, $birth, $winId, $delivery, $dryRun);
            if (!$generated['ok']) {
                self::record($winId, [
                    'status' => 'failed',
                    'stage' => 'report',
                    'error' => $generated['error'],
                    'attempts' => $attempts,
                    'job_id' => $generated['job_id'],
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
                    'job_id' => $generated['job_id'],
                    'updated_at' => time(),
                ]);
                return ['ok' => true, 'skipped' => false, 'status' => 'generating', 'error' => null];
            }
            $markdown = (string) $generated['markdown'];
            @file_put_contents($reportPath, $markdown, LOCK_EX);
        }

        $fresh = NatalGiftStore::findClaim((string) ($win['claim_token'] ?? ''));
        $mailWin = is_array($fresh['win'] ?? null) ? $fresh['win'] : $win;
        $mailWin['email'] = $email;
        $mailWin['birth'] = $birth;

        $mailed = self::mail($config, $mailWin, $markdown, $dryRun);
        if (!$mailed['ok']) {
            self::record($winId, [
                'status' => 'failed',
                'stage' => 'mail',
                'error' => $mailed['error'],
                'attempts' => $attempts,
                'job_id' => $delivery['job_id'] ?? null,
                'report_path' => $reportPath,
                'updated_at' => time(),
            ]);
            return ['ok' => false, 'skipped' => false, 'status' => 'failed', 'error' => $mailed['error']];
        }

        self::record($winId, [
            'status' => $dryRun ? 'dry_run' : 'mailed',
            'stage' => 'mail',
            'error' => null,
            'attempts' => $attempts,
            'job_id' => $delivery['job_id'] ?? null,
            'report_path' => $reportPath,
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
     * @return array{ok:bool, job_id:?string, markdown:?string, error:?string}
     */
    private static function generate(array $config, array $birth, string $winId, array $delivery, bool $dryRun): array
    {
        if (self::$generator !== null) {
            $result = (self::$generator)($birth, $winId);
            return is_array($result) ? $result + ['ok' => false, 'job_id' => null, 'markdown' => null, 'error' => 'bad_stub'] : [
                'ok' => false,
                'job_id' => null,
                'markdown' => null,
                'error' => 'bad_stub',
            ];
        }

        if ($dryRun) {
            return [
                'ok' => true,
                'job_id' => 'dry-run-' . $winId,
                'markdown' => "# Natal psychological report\n\nDry-run English report for " . (string) ($birth['name'] ?? 'winner') . ".\n",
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
    private static function mail(array $config, array $win, string $markdown, bool $dryRun): array
    {
        if (self::$mailer !== null) {
            $result = (self::$mailer)($win, $markdown, $dryRun);
            return is_array($result)
                ? ['ok' => !empty($result['ok']), 'error' => isset($result['error']) ? (string) $result['error'] : null]
                : ['ok' => false, 'error' => 'bad_stub'];
        }

        $sent = (new NatalGiftMailer($config))->sendHandoff($win, $markdown, $dryRun);
        return ['ok' => !empty($sent['ok']), 'error' => $sent['error'] ?? null];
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
}
