<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\FeedbackMailer;
use App\Support\FeedbackThrottle;

/**
 * Visitor feedback (bug / suggestion) → email to support inbox.
 */
final class FeedbackController extends Controller
{
    private const MAX_MESSAGE = 2000;
    private const MAX_EMAIL = 120;
    private const MAX_URL = 500;

    public function submit(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(405, ['ok' => false, 'error' => 'method', 'message' => $this->t('feedback.error_method')]);
            return;
        }

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            // Also accept classic form posts.
            $body = $_POST;
        }
        if (!is_array($body)) {
            $this->json(400, ['ok' => false, 'error' => 'bad_request', 'message' => $this->t('feedback.error')]);
            return;
        }

        // Honeypot: bots fill hidden "website" / "company" fields.
        $honeypot = trim((string) ($body['website'] ?? $body['company'] ?? ''));
        if ($honeypot !== '') {
            // Fake success so scrapers do not retry aggressively.
            $this->json(200, ['ok' => true, 'message' => $this->t('feedback.thanks')]);
            return;
        }

        $ip = $this->clientIp();
        if (!FeedbackThrottle::allow($ip)) {
            $this->json(429, [
                'ok' => false,
                'error' => 'throttle',
                'message' => $this->t('feedback.error_throttle'),
            ]);
            return;
        }

        $type = strtolower(trim((string) ($body['type'] ?? '')));
        if (!in_array($type, ['bug', 'suggestion'], true)) {
            $this->json(422, [
                'ok' => false,
                'error' => 'type',
                'message' => $this->t('feedback.error_type'),
            ]);
            return;
        }

        $message = $this->sanitizeMessage((string) ($body['message'] ?? ''));
        if ($message === '') {
            $this->json(422, [
                'ok' => false,
                'error' => 'empty',
                'message' => $this->t('feedback.error_empty'),
            ]);
            return;
        }
        if (mb_strlen($message) > self::MAX_MESSAGE) {
            $this->json(422, [
                'ok' => false,
                'error' => 'too_long',
                'message' => $this->t('feedback.error_long'),
            ]);
            return;
        }

        $email = trim(strip_tags((string) ($body['email'] ?? '')));
        if ($email !== '') {
            $email = mb_substr($email, 0, self::MAX_EMAIL);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->json(422, [
                    'ok' => false,
                    'error' => 'email',
                    'message' => $this->t('feedback.error_email'),
                ]);
                return;
            }
        }

        $pageUrl = trim(strip_tags((string) ($body['page_url'] ?? '')));
        $pageUrl = mb_substr($pageUrl, 0, self::MAX_URL);
        if ($pageUrl === '') {
            $pageUrl = (string) ($this->config['url'] ?? '');
        }

        $tz = (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');
        try {
            $now = new \DateTimeImmutable('now', new \DateTimeZone($tz));
        } catch (\Throwable) {
            $now = new \DateTimeImmutable('now');
        }

        $payload = [
            'type' => $type,
            'message' => $message,
            'email' => $email,
            'page_url' => $pageUrl,
            'timestamp' => $now->format('Y-m-d H:i:s T'),
        ];

        $mailer = new FeedbackMailer($this->config);
        $sent = $mailer->send($payload);
        if (!$sent) {
            $this->json(502, [
                'ok' => false,
                'error' => 'mail',
                'message' => $this->t('feedback.error_mail'),
            ]);
            return;
        }

        FeedbackThrottle::record($ip);
        $this->json(200, [
            'ok' => true,
            'message' => $this->t('feedback.thanks'),
        ]);
    }

    private function sanitizeMessage(string $text): string
    {
        $text = trim(strip_tags($text));
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function clientIp(): ?string
    {
        $candidates = [
            (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        ];
        foreach ($candidates as $raw) {
            if ($raw === '') {
                continue;
            }
            $parts = array_map('trim', explode(',', $raw));
            foreach ($parts as $part) {
                if (filter_var($part, FILTER_VALIDATE_IP)) {
                    return $part;
                }
            }
        }

        return null;
    }

    /** @param array<string, mixed> $payload */
    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
