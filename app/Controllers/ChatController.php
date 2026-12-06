<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\ChatQuota;
use App\Support\I18n;

/**
 * Server-side proxy for FreeAstroAPI Hosted Western AI Chat.
 * Keeps FREE_ASTRO_API_KEY off the browser.
 */
final class ChatController extends Controller
{
    public function ask(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(405, ['error' => true, 'message' => $this->t('chat.method')]);
            return;
        }

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $this->json(400, ['error' => true, 'message' => $this->t('chat.bad_request')]);
            return;
        }

        $message = trim((string) ($body['message'] ?? ''));
        if ($message === '' || mb_strlen($message) > 4000) {
            $this->json(422, ['error' => true, 'message' => $this->t('chat.message_invalid')]);
            return;
        }

        $fingerprint = isset($body['fingerprint']) ? (string) $body['fingerprint'] : null;
        $quota = ChatQuota::status($fingerprint);
        if ($quota['limited']) {
            $this->json(429, [
                'error' => true,
                'code' => 'chat_limit',
                'message' => $this->t('chat.limit'),
                'quota' => [
                    'used' => $quota['used'],
                    'remaining' => 0,
                    'limit' => ChatQuota::MAX_QUERIES,
                ],
            ]);
            return;
        }

        $astro = new AstroService($this->config);
        if (!$astro->hasApiKey()) {
            $this->json(503, ['error' => true, 'message' => $this->t('api.missing')]);
            return;
        }

        $profile = $this->normalizeProfile(is_array($body['profile'] ?? null) ? $body['profile'] : []);
        if ($profile === null) {
            $this->json(422, ['error' => true, 'message' => $this->t('chat.profile_required')]);
            return;
        }

        $locale = I18n::normalize((string) ($body['locale'] ?? $this->lang()));
        $conversationId = isset($body['conversation_id']) ? trim((string) $body['conversation_id']) : '';
        $conversationId = mb_substr($conversationId, 0, 120);

        $payload = [
            'message' => $message,
            'memory' => 'thread',
            'profile' => $profile,
            'locale' => $locale === 'en' ? 'en' : 'es',
            'tone' => 'clear',
            'debug' => false,
        ];
        if ($conversationId !== '') {
            $payload['conversation_id'] = $conversationId;
        }

        $idempotency = isset($body['idempotency_key'])
            ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $body['idempotency_key'])
            : null;
        $idempotency = is_string($idempotency) && $idempotency !== ''
            ? substr($idempotency, 0, 64)
            : bin2hex(random_bytes(16));

        try {
            $result = $astro->westernChat($payload, $idempotency);
        } catch (\Throwable $e) {
            $this->json(502, [
                'error' => true,
                'message' => $this->t('chat.error'),
                'detail' => !empty($this->config['debug']) ? $e->getMessage() : null,
            ]);
            return;
        }

        if (!empty($result['error'])) {
            $http = (int) ($result['http_code'] ?? 502);
            if ($http === 429) {
                $this->json(429, [
                    'error' => true,
                    'message' => $this->t('api.rate_limit'),
                ]);
                return;
            }
            $this->json($http >= 400 && $http < 600 ? $http : 502, [
                'error' => true,
                'message' => $this->t('chat.error'),
                'detail' => !empty($this->config['debug'])
                    ? (string) ($result['message'] ?? '')
                    : null,
            ]);
            return;
        }

        $reply = is_string($result['reply'] ?? null) ? (string) $result['reply'] : '';
        if ($reply === '') {
            $this->json(502, ['error' => true, 'message' => $this->t('chat.error')]);
            return;
        }

        $after = ChatQuota::consume($fingerprint);

        $this->json(200, [
            'reply' => $reply,
            'conversation_id' => is_string($result['conversation_id'] ?? null)
                ? (string) $result['conversation_id']
                : null,
            'needs_birth_data' => (bool) ($result['needs_birth_data'] ?? false),
            'quota' => [
                'used' => $after['used'],
                'remaining' => $after['remaining'],
                'limit' => ChatQuota::MAX_QUERIES,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function normalizeProfile(array $raw): ?array
    {
        $year = (int) ($raw['year'] ?? 0);
        $month = (int) ($raw['month'] ?? 0);
        $day = (int) ($raw['day'] ?? 0);
        if ($year < 1800 || $year > 2100 || $month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        $city = trim((string) ($raw['city'] ?? ''));
        $hasCoords = isset($raw['lat'], $raw['lng']);
        if ($city === '' && !$hasCoords) {
            return null;
        }

        $profile = [
            'name' => trim((string) ($raw['name'] ?? '')) !== ''
                ? trim((string) $raw['name'])
                : 'Visitante',
            'year' => $year,
            'month' => $month,
            'day' => $day,
            'hour' => max(0, min(23, (int) ($raw['hour'] ?? 12))),
            'minute' => max(0, min(59, (int) ($raw['minute'] ?? 0))),
            'time_known' => !isset($raw['time_known']) || (bool) $raw['time_known'],
            'house_system' => 'placidus',
            'zodiac_type' => 'tropical',
        ];

        if ($city !== '') {
            $profile['city'] = $city;
        }
        if ($hasCoords) {
            $profile['lat'] = (float) $raw['lat'];
            $profile['lng'] = (float) $raw['lng'];
        }
        $tz = trim((string) ($raw['tz_str'] ?? ''));
        if ($tz !== '') {
            $profile['tz_str'] = $tz;
        }

        return $profile;
    }
}
