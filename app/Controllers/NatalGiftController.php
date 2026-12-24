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

        try {
            NatalGiftDelivery::afterEmailSaved($this->config, $token);
        } catch (\Throwable) {
            // The email and birth data stay saved so delivery can be retried.
        }

        $this->json(200, ['ok' => true, 'message' => $this->t('gift.thanks')]);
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
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }
}
