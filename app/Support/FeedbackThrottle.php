<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Simple IP rate limit for visitor feedback (Hostinger-friendly JSON under storage/cache).
 */
final class FeedbackThrottle
{
    private const THROTTLE_SECONDS = 60 * 15;
    private const THROTTLE_MAX = 5;

    public static function allow(?string $ip): bool
    {
        $key = self::throttleKey($ip);
        $path = self::throttlePath($key);
        if (!is_readable($path)) {
            return true;
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return true;
        }
        $windowStart = (int) ($data['window_start'] ?? 0);
        $count = (int) ($data['count'] ?? 0);
        if ($windowStart <= 0 || (time() - $windowStart) > self::THROTTLE_SECONDS) {
            return true;
        }

        return $count < self::THROTTLE_MAX;
    }

    public static function record(?string $ip): void
    {
        $key = self::throttleKey($ip);
        $dir = self::storeDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $path = self::throttlePath($key);
        $windowStart = time();
        $count = 1;
        if (is_readable($path)) {
            $raw = file_get_contents($path);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (is_array($data)) {
                $prevStart = (int) ($data['window_start'] ?? 0);
                $prevCount = (int) ($data['count'] ?? 0);
                if ($prevStart > 0 && (time() - $prevStart) <= self::THROTTLE_SECONDS) {
                    $windowStart = $prevStart;
                    $count = $prevCount + 1;
                }
            }
        }
        @file_put_contents($path, json_encode([
            'window_start' => $windowStart,
            'count' => $count,
            'updated_at' => time(),
        ], JSON_THROW_ON_ERROR), LOCK_EX);
    }

    private static function throttleKey(?string $ip): string
    {
        $ip = is_string($ip) ? trim($ip) : '';
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return 'unknown';
        }

        return hash('sha256', $ip);
    }

    private static function storeDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/feedback';
    }

    private static function throttlePath(string $key): string
    {
        $safe = preg_replace('/[^a-f0-9]/', '', $key) ?: 'unknown';

        return self::storeDir() . '/throttle-' . substr($safe, 0, 40) . '.json';
    }
}
