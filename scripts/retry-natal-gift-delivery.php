#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Retry natal gift report generation and the handoff mail to Euge.
 * Preview wins are ignored. Dry-run does not call the report API or send mail.
 *
 * Usage: php scripts/retry-natal-gift-delivery.php
 */

$root = dirname(__DIR__);
$config = require $root . '/bootstrap/app.php';

use App\Services\NatalGiftDelivery;

$results = NatalGiftDelivery::retryPending($config);
$failed = 0;
foreach ($results as $result) {
    $status = (string) ($result['status'] ?? 'unknown');
    $error = $result['error'] ?? null;
    echo $status . ($error ? ' ' . $error : '') . "\n";
    if (empty($result['ok'])) {
        $failed++;
    }
}

if ($results === []) {
    echo "retry-natal-gift-delivery: nothing pending\n";
    exit(0);
}

exit($failed > 0 ? 1 : 0);
