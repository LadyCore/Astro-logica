<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Soft 3-query visitor limit for Hosted AI Chat (cookie + fingerprint file).
 * Not a login wall — just slows casual reuse without an account.
 */
final class ChatQuota
{
    public const MAX_QUERIES = 3;

    public const COOKIE_NAME = 'astro_chat_used';

    private const TTL_SECONDS = 60 * 60 * 24 * 30;

    /**
     * @return array{used:int, remaining:int, limited:bool, visitor_id:string}
     */
    public static function status(?string $fingerprint = null): array
    {
        $visitorId = self::visitorId($fingerprint);
        $cookieUsed = self::cookieUsed();
        $fileUsed = self::fileUsed($visitorId);
        $used = max($cookieUsed, $fileUsed);
        $used = max(0, min(self::MAX_QUERIES, $used));
        $remaining = max(0, self::MAX_QUERIES - $used);

        return [
            'used' => $used,
            'remaining' => $remaining,
            'limited' => $remaining <= 0,
            'visitor_id' => $visitorId,
        ];
    }

    /**
     * Persist an incremented use after a successful chat reply.
     *
     * @return array{used:int, remaining:int, limited:bool, visitor_id:string}
     */
    public static function consume(?string $fingerprint = null): array
    {
        $status = self::status($fingerprint);
        if ($status['limited']) {
            return $status;
        }

        $used = $status['used'] + 1;
        self::writeCookie($used);
        self::writeFile($status['visitor_id'], $used);

        return [
            'used' => $used,
            'remaining' => max(0, self::MAX_QUERIES - $used),
            'limited' => $used >= self::MAX_QUERIES,
            'visitor_id' => $status['visitor_id'],
        ];
    }

    public static function visitorId(?string $fingerprint = null): string
    {
        $fp = is_string($fingerprint) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $fingerprint) : '';
        $fp = is_string($fp) ? substr($fp, 0, 64) : '';
        if ($fp !== '') {
            return 'fp_' . $fp;
        }

        $cookieId = isset($_COOKIE['astro_chat_vid']) ? (string) $_COOKIE['astro_chat_vid'] : '';
        if ($cookieId !== '' && preg_match('/^[a-f0-9]{16,40}$/', $cookieId)) {
            return 'vid_' . $cookieId;
        }

        $vid = bin2hex(random_bytes(12));
        if (!headers_sent()) {
            setcookie('astro_chat_vid', $vid, [
                'expires' => time() + self::TTL_SECONDS,
                'path' => '/',
                'secure' => false,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE['astro_chat_vid'] = $vid;

        return 'vid_' . $vid;
    }

    private static function cookieUsed(): int
    {
        $raw = isset($_COOKIE[self::COOKIE_NAME]) ? (string) $_COOKIE[self::COOKIE_NAME] : '0';
        return max(0, min(self::MAX_QUERIES, (int) $raw));
    }

    private static function writeCookie(int $used): void
    {
        $used = max(0, min(self::MAX_QUERIES, $used));
        $_COOKIE[self::COOKIE_NAME] = (string) $used;
        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, (string) $used, [
                'expires' => time() + self::TTL_SECONDS,
                'path' => '/',
                'secure' => false,
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }
    }

    private static function quotaDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/chat-quota';
    }

    private static function filePath(string $visitorId): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $visitorId) ?: 'anon';
        return self::quotaDir() . '/' . $safe . '.json';
    }

    private static function fileUsed(string $visitorId): int
    {
        $path = self::filePath($visitorId);
        if (!is_readable($path)) {
            return 0;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return 0;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return 0;
        }
        $updated = (int) ($data['updated_at'] ?? 0);
        if ($updated > 0 && (time() - $updated) > self::TTL_SECONDS) {
            return 0;
        }
        return max(0, min(self::MAX_QUERIES, (int) ($data['used'] ?? 0)));
    }

    private static function writeFile(string $visitorId, int $used): void
    {
        $dir = self::quotaDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = json_encode([
            'used' => max(0, min(self::MAX_QUERIES, $used)),
            'updated_at' => time(),
        ], JSON_THROW_ON_ERROR);
        @file_put_contents(self::filePath($visitorId), $payload, LOCK_EX);
    }
}
