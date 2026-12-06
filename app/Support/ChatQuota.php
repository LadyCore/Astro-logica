<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Soft query limit per person for Hosted AI Chat.
 * Scoped by normalized birth-form name + cookie / fingerprint file.
 * Free allowance: FREE_QUERIES. Paid bank-transfer packs add bonus queries
 * (see ChatUnlockStore). Changing the name (normalized) resets the counter.
 */
final class ChatQuota
{
    public const FREE_QUERIES = 3;

    /** @deprecated Use FREE_QUERIES — kept for call sites that meant the free pack size. */
    public const MAX_QUERIES = self::FREE_QUERIES;

    public const COOKIE_NAME = 'astro_chat_quota';

    private const TTL_SECONDS = 60 * 60 * 24 * 30;

    /**
     * @return array{
     *   used:int,
     *   remaining:int,
     *   limited:bool,
     *   visitor_id:string,
     *   person_key:string,
     *   limit:int,
     *   bonus:int,
     *   free:int
     * }
     */
    public static function status(?string $fingerprint = null, ?string $personName = null): array
    {
        $personKey = self::normalizePersonKey((string) ($personName ?? ''));
        $visitorId = self::visitorId($fingerprint, $personKey);
        $bonus = ChatUnlockStore::bonusFor($visitorId, $personKey);
        $limit = self::FREE_QUERIES + max(0, $bonus);

        $cookieUsed = self::cookieUsed($personKey);
        $fileUsed = self::fileUsed($visitorId);
        $used = max($cookieUsed, $fileUsed);
        $used = max(0, $used);
        // Do not clamp used above limit — remaining floors at 0 until a pack unlocks.
        $remaining = max(0, $limit - $used);

        return [
            'used' => $used,
            'remaining' => $remaining,
            'limited' => $remaining <= 0,
            'visitor_id' => $visitorId,
            'person_key' => $personKey,
            'limit' => $limit,
            'bonus' => max(0, $bonus),
            'free' => self::FREE_QUERIES,
        ];
    }

    /**
     * Persist an incremented use after a successful chat reply.
     *
     * @return array{
     *   used:int,
     *   remaining:int,
     *   limited:bool,
     *   visitor_id:string,
     *   person_key:string,
     *   limit:int,
     *   bonus:int,
     *   free:int
     * }
     */
    public static function consume(?string $fingerprint = null, ?string $personName = null): array
    {
        $status = self::status($fingerprint, $personName);
        if ($status['limited']) {
            return $status;
        }

        $used = $status['used'] + 1;
        self::writeCookie($status['person_key'], $used);
        self::writeFile($status['visitor_id'], $used, $status['person_key']);

        $remaining = max(0, $status['limit'] - $used);

        return [
            'used' => $used,
            'remaining' => $remaining,
            'limited' => $remaining <= 0,
            'visitor_id' => $status['visitor_id'],
            'person_key' => $status['person_key'],
            'limit' => $status['limit'],
            'bonus' => $status['bonus'],
            'free' => self::FREE_QUERIES,
        ];
    }

    /**
     * Public bank-transfer pack config for the chat UI (never includes UNLOCK_TOKEN).
     *
     * @param array<string, mixed> $config
     * @return array{
     *   enabled:bool,
     *   queries:int,
     *   price_usd:string,
     *   price_ars:?string,
     *   alias:string,
     *   cbu:string,
     *   holder:string,
     *   contact_email:string
     * }
     */
    public static function packPublicConfig(array $config): array
    {
        $pack = is_array($config['chat_pack'] ?? null) ? $config['chat_pack'] : [];
        $alias = trim((string) ($pack['bank_alias'] ?? ''));
        $cbu = trim((string) ($pack['bank_cbu'] ?? ''));
        $holder = trim((string) ($pack['bank_holder'] ?? ''));
        $email = trim((string) ($pack['contact_email'] ?? 'astro.logica.uge@gmail.com'));
        $queries = max(1, (int) ($pack['queries'] ?? 3));
        $priceUsd = trim((string) ($pack['price_usd'] ?? '1.25'));
        $priceArsRaw = $pack['price_ars'] ?? null;
        $priceArs = is_string($priceArsRaw) && trim($priceArsRaw) !== ''
            ? trim($priceArsRaw)
            : null;

        $enabled = $alias !== '' || $cbu !== '';

        return [
            'enabled' => $enabled,
            'queries' => $queries,
            'price_usd' => $priceUsd !== '' ? $priceUsd : '1.25',
            'price_ars' => $priceArs,
            'alias' => $alias !== '' ? $alias : '—',
            'cbu' => $cbu !== '' ? $cbu : '—',
            'holder' => $holder !== '' ? $holder : 'Astro-lógica',
            'contact_email' => $email !== '' ? $email : 'astro.logica.uge@gmail.com',
        ];
    }

    /**
     * Normalize birth-form name for quota scoping (" Euge " / "euge" → same key).
     */
    public static function normalizePersonKey(string $name): string
    {
        $name = trim(mb_strtolower($name, 'UTF-8'));
        if ($name === '') {
            return 'anon';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        if (is_string($ascii) && $ascii !== '') {
            $name = strtolower($ascii);
        }

        $name = preg_replace('/[^a-z0-9]+/', '-', $name) ?? '';
        $name = trim($name, '-');

        return $name !== '' ? substr($name, 0, 48) : 'anon';
    }

    public static function visitorId(?string $fingerprint, string $personKey): string
    {
        $fp = is_string($fingerprint) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $fingerprint) : '';
        $fp = is_string($fp) ? substr($fp, 0, 64) : '';
        $personKey = self::normalizePersonKey($personKey);

        if ($fp !== '') {
            return 'fp_' . $fp . '_n_' . $personKey;
        }

        $cookieId = isset($_COOKIE['astro_chat_vid']) ? (string) $_COOKIE['astro_chat_vid'] : '';
        if ($cookieId === '' || !preg_match('/^[a-f0-9]{16,40}$/', $cookieId)) {
            $cookieId = bin2hex(random_bytes(12));
            if (!headers_sent()) {
                setcookie('astro_chat_vid', $cookieId, [
                    'expires' => time() + self::TTL_SECONDS,
                    'path' => '/',
                    'secure' => false,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            $_COOKIE['astro_chat_vid'] = $cookieId;
        }

        return 'vid_' . $cookieId . '_n_' . $personKey;
    }

    private static function cookieUsed(string $personKey): int
    {
        $raw = isset($_COOKIE[self::COOKIE_NAME]) ? (string) $_COOKIE[self::COOKIE_NAME] : '';
        if ($raw === '') {
            // Ignore legacy flat astro_chat_used — it was not name-scoped.
            return 0;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return 0;
        }

        $storedKey = self::normalizePersonKey((string) ($data['k'] ?? ''));
        if ($storedKey !== $personKey) {
            // Different person name → fresh free allowance (bonus stays visitor-scoped).
            return 0;
        }

        return max(0, (int) ($data['u'] ?? 0));
    }

    private static function writeCookie(string $personKey, int $used): void
    {
        $used = max(0, $used);
        $payload = json_encode([
            'k' => $personKey,
            'u' => $used,
        ], JSON_THROW_ON_ERROR);

        $_COOKIE[self::COOKIE_NAME] = $payload;
        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, $payload, [
                'expires' => time() + self::TTL_SECONDS,
                'path' => '/',
                'secure' => false,
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
            // Clear legacy flat counter so it cannot inflate a fresh name.
            setcookie('astro_chat_used', '', [
                'expires' => time() - 3600,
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
        return max(0, (int) ($data['used'] ?? 0));
    }

    private static function writeFile(string $visitorId, int $used, string $personKey): void
    {
        $dir = self::quotaDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = json_encode([
            'used' => max(0, $used),
            'person_key' => $personKey,
            'updated_at' => time(),
        ], JSON_THROW_ON_ERROR);
        @file_put_contents(self::filePath($visitorId), $payload, LOCK_EX);
    }
}
