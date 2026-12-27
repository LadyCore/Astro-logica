<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\NatalGiftDelivery;
use App\Support\NatalGiftStore;

/**
 * Collect the winner email for the natal reading gift.
 * After a real save, delivery hands the English report and that email to Euge.
 * Preview saves stay on the preview ledger and do not generate a report.
 */
final class NatalGiftController extends Controller
{
    public function claim(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(405, ['ok' => false, 'error' => 'method', 'message' => $this->t('gift.error_method')]);
            return;
        }

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $body = $_POST;
        }
        if (!is_array($body)) {
            $this->json(400, ['ok' => false, 'error' => 'bad_request', 'message' => $this->t('gift.error')]);
            return;
        }

        $token = (string) ($body['claim_token'] ?? '');
        $email = (string) ($body['email'] ?? '');
        $result = NatalGiftStore::saveEmail($token, $email);
        if (!$result['ok']) {
            $key = $result['error'] === 'email' ? 'gift.error_email' : 'gift.error';
            $this->json(422, ['ok' => false, 'error' => $result['error'], 'message' => $this->t($key)]);
            return;
        }

        $preview = false;
        try {
            $delivery = NatalGiftDelivery::afterEmailSaved($this->config, $token);
            $preview = ($delivery['status'] ?? '') === 'preview';
        } catch (\Throwable) {
            // The email and birth data stay saved so delivery can be retried.
        }

        // Thanks is not delivery. The visitor can leave while the site keeps
        // checking until the English report is ready and mailed to Euge.
        $this->json(200, ['ok' => true, 'message' => $this->t('gift.thanks')]);
        $this->releaseVisitor();

        if ($preview) {
            return;
        }

        try {
            NatalGiftDelivery::watchUntilSettled($this->config, $token);
        } catch (\Throwable) {
            // Pending deliveries are retried on later page loads.
        }
    }

    public function decline(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(405, ['ok' => false, 'error' => 'method', 'message' => $this->t('gift.error_method')]);
            return;
        }

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $body = $_POST;
        }
        if (!is_array($body)) {
            $this->json(400, ['ok' => false, 'error' => 'bad_request', 'message' => $this->t('gift.error')]);
            return;
        }

        $result = NatalGiftStore::decline((string) ($body['claim_token'] ?? ''));
        if (!$result['ok']) {
            $this->json(422, ['ok' => false, 'error' => $result['error'], 'message' => $this->t('gift.error')]);
            return;
        }

        $this->json(200, ['ok' => true, 'released' => !empty($result['released'])]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(int $status, array $payload): void
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $body = is_string($encoded) ? $encoded : '{"ok":false}';
        http_response_code($status);
        header('Content-Length: ' . (string) strlen($body));
        header('Connection: close');
        echo $body;
    }

    private function releaseVisitor(): void
    {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
            return;
        }
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
            return;
        }
        if (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @flush();
    }
}
