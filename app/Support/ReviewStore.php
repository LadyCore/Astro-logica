<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Public site reviews for Sobre Astro-lógica.
 * Hostinger-friendly JSON under storage/cache/reviews/.
 */
final class ReviewStore
{
    public const MAX_TEXT = 500;
    public const MAX_NAME = 80;
    public const MIN_STARS = 1;
    public const MAX_STARS = 5;

    private const THROTTLE_SECONDS = 60 * 15;
    private const THROTTLE_MAX = 3;

    /**
     * @return list<array{id:string, stars:int, text:string, name:string, created_at:int}>
     */
    public static function all(): array
    {
        $path = self::reviewsPath();
        if (!is_readable($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data) || !is_array($data['reviews'] ?? null)) {
            return [];
        }

        $out = [];
        foreach ($data['reviews'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $normalized = self::normalizeStored($row);
            if ($normalized !== null) {
                $out[] = $normalized;
            }
        }

        // Newest first (clear public order).
        usort($out, static fn (array $a, array $b): int => ($b['created_at'] <=> $a['created_at']));

        return $out;
    }

    /**
     * @return array{ok:bool, review:?array{id:string, stars:int, text:string, name:string, created_at:int}, error:?string}
     */
    public static function add(int $stars, string $text, string $displayName = '', ?string $ip = null): array
    {
        $stars = max(self::MIN_STARS, min(self::MAX_STARS, $stars));
        $text = self::sanitizeText($text);
        $name = self::sanitizeName($displayName);

        if ($text === '') {
            return ['ok' => false, 'review' => null, 'error' => 'empty'];
        }
        if (mb_strlen($text) > self::MAX_TEXT) {
            return ['ok' => false, 'review' => null, 'error' => 'too_long'];
        }

        if (!self::allowPost($ip)) {
            return ['ok' => false, 'review' => null, 'error' => 'throttle'];
        }

        $review = [
            'id' => bin2hex(random_bytes(8)),
            'stars' => $stars,
            'text' => $text,
            'name' => $name !== '' ? $name : 'Anónimo',
            'created_at' => time(),
        ];

        $all = self::all();
        // Prepend so newest stays first even before re-sort.
        array_unshift($all, $review);
        // Cap storage growth (keep newest 200).
        $all = array_slice($all, 0, 200);
        self::writeAll($all);
        self::recordPost($ip);

        return ['ok' => true, 'review' => $review, 'error' => null];
    }

    private static function sanitizeText(string $text): string
    {
        $text = trim(strip_tags($text));
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    private static function sanitizeName(string $name): string
    {
        $name = trim(strip_tags($name));
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        $name = trim($name);
        if ($name === '') {
            return '';
        }
        return mb_substr($name, 0, self::MAX_NAME);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id:string, stars:int, text:string, name:string, created_at:int}|null
     */
    private static function normalizeStored(array $row): ?array
    {
        $text = self::sanitizeText((string) ($row['text'] ?? ''));
        if ($text === '') {
            return null;
        }
        $stars = (int) ($row['stars'] ?? 0);
        if ($stars < self::MIN_STARS || $stars > self::MAX_STARS) {
            return null;
        }
        $id = preg_replace('/[^a-f0-9]/', '', (string) ($row['id'] ?? '')) ?: bin2hex(random_bytes(4));
        $name = self::sanitizeName((string) ($row['name'] ?? ''));
        if ($name === '') {
            $name = 'Anónimo';
        }
        $created = (int) ($row['created_at'] ?? 0);
        if ($created <= 0) {
            $created = time();
        }

        return [
            'id' => substr($id, 0, 32),
            'stars' => $stars,
            'text' => mb_substr($text, 0, self::MAX_TEXT),
            'name' => $name,
            'created_at' => $created,
        ];
    }

    /**
     * @param list<array{id:string, stars:int, text:string, name:string, created_at:int}> $reviews
     */
    private static function writeAll(array $reviews): void
    {
        $dir = self::storeDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = json_encode([
            'updated_at' => time(),
            'reviews' => array_values($reviews),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        @file_put_contents(self::reviewsPath(), $payload, LOCK_EX);
    }

    private static function allowPost(?string $ip): bool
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

    private static function recordPost(?string $ip): void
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
        return dirname(__DIR__, 2) . '/storage/cache/reviews';
    }

    private static function reviewsPath(): string
    {
        return self::storeDir() . '/reviews.json';
    }

    private static function throttlePath(string $key): string
    {
        $safe = preg_replace('/[^a-f0-9]/', '', $key) ?: 'unknown';
        return self::storeDir() . '/throttle-' . substr($safe, 0, 40) . '.json';
    }
}
