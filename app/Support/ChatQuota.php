<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Soft query limit per person for Hosted AI Chat.
 *
 * Single source of truth is the name-scoped person ledger under
 * storage/cache/chat-quota/person-*.json (used + bonus). Cookies mirror used
 * for convenience; paid packs credit bonus by person_key (not fingerprint).
 */
final class ChatQuota
{
    public const FREE_QUERIES = 1;

    /** @deprecated Use FREE_QUERIES */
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
        $ledger = self::readLedger($personKey);

        // Paid credits are name-scoped (MP webhook + admin emergency + legacy codes).
        $bonus = max(
            (int) ($ledger['bonus'] ?? 0),
            ChatPaymentStore::bonusForPerson($personKey),
            ChatUnlockStore::bonusForPerson($personKey),
        );
        $limit = self::FREE_QUERIES + max(0, $bonus);

        $cookieUsed = self::cookieUsed($personKey);
        $ledgerUsed = max(0, (int) ($ledger['used'] ?? 0));
        // Legacy visitor files may still hold a higher used count.
        $fileUsed = self::fileUsed($visitorId);
        $used = max($cookieUsed, $ledgerUsed, $fileUsed);
        $used = max(0, $used);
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
        self::persistUsed($status['person_key'], $status['visitor_id'], $used, $status['bonus']);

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
     * Set person-ledger bonus to at least the sum of paid redeem codes for that name.
     */
    public static function syncBonusFromPaidCodes(string $personKey): array
    {
        return self::syncBonusFromPayments($personKey);
    }

    /**
     * Set person-ledger bonus from Mercado Pago credits + legacy redeem codes.
     */
    public static function syncBonusFromPayments(string $personKey): array
    {
        $personKey = self::normalizePersonKey($personKey);
        $ledger = self::readLedger($personKey);
        $fromPayments = ChatPaymentStore::bonusForPerson($personKey);
        $fromCodes = ChatUnlockStore::bonusForPerson($personKey);
        $bonus = max(0, (int) ($ledger['bonus'] ?? 0), $fromPayments, $fromCodes);
        $used = max(0, (int) ($ledger['used'] ?? 0));
        self::writeLedger($personKey, $used, $bonus);

        return self::status(null, $personKey);
    }

    /**
     * @param array<string, mixed> $config
     * @return array{
     *   enabled:bool,
     *   queries:int,
     *   price_usd:string,
     *   price_ars:string,
     *   currency:string,
     *   contact_email:string,
     *   public_key:string
     * }
     */
    public static function packPublicConfig(array $config): array
    {
        $pack = is_array($config['chat_pack'] ?? null) ? $config['chat_pack'] : [];
        $token = trim((string) ($pack['mp_access_token'] ?? ''));
        $publicKey = trim((string) ($pack['mp_public_key'] ?? ''));
        $email = trim((string) ($pack['contact_email'] ?? 'astro.logica.uge@gmail.com'));
        $queries = max(1, (int) ($pack['queries'] ?? 3));
        $priceUsd = trim((string) ($pack['price_usd'] ?? '1.25'));
        $priceArs = trim((string) ($pack['price_ars'] ?? '1500'));
        $currency = strtoupper(trim((string) ($pack['currency'] ?? 'ARS')));
        if ($currency === '') {
            $currency = 'ARS';
        }
        if ($priceArs === '' || !is_numeric($priceArs) || (float) $priceArs <= 0) {
            $priceArs = '1500';
        }

        // Happy path requires Mercado Pago access token. Missing → "pago no disponible".
        $enabled = $token !== '';

        return [
            'enabled' => $enabled,
            'queries' => $queries,
            'price_usd' => $priceUsd !== '' ? $priceUsd : '1.25',
            'price_ars' => $priceArs,
            'currency' => $currency,
            'contact_email' => $email !== '' ? $email : 'astro.logica.uge@gmail.com',
            'public_key' => $publicKey,
        ];
    }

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

    private static function persistUsed(string $personKey, string $visitorId, int $used, int $bonus): void
    {
        $used = max(0, $used);
        self::writeCookie($personKey, $used);
        self::writeLedger($personKey, $used, max(0, $bonus));
        self::writeFile($visitorId, $used, $personKey);
    }

    /**
     * @return array{person_key:string, used:int, bonus:int, updated_at:int}
     */
    private static function readLedger(string $personKey): array
    {
        $personKey = self::normalizePersonKey($personKey);
        $path = self::ledgerPath($personKey);
        if (!is_readable($path)) {
            return [
                'person_key' => $personKey,
                'used' => 0,
                'bonus' => 0,
                'updated_at' => 0,
            ];
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return [
                'person_key' => $personKey,
                'used' => 0,
                'bonus' => 0,
                'updated_at' => 0,
            ];
        }
        $updated = (int) ($data['updated_at'] ?? 0);
        if ($updated > 0 && (time() - $updated) > self::TTL_SECONDS) {
            // Keep bonus (paid) across TTL; only soft-expire unused free used counts.
            return [
                'person_key' => $personKey,
                'used' => 0,
                'bonus' => max(0, (int) ($data['bonus'] ?? 0)),
                'updated_at' => $updated,
            ];
        }

        return [
            'person_key' => $personKey,
            'used' => max(0, (int) ($data['used'] ?? 0)),
            'bonus' => max(0, (int) ($data['bonus'] ?? 0)),
            'updated_at' => $updated,
        ];
    }

    private static function writeLedger(string $personKey, int $used, int $bonus): void
    {
        $personKey = self::normalizePersonKey($personKey);
        $dir = self::quotaDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = json_encode([
            'person_key' => $personKey,
            'used' => max(0, $used),
            'bonus' => max(0, $bonus),
            'updated_at' => time(),
        ], JSON_THROW_ON_ERROR);
        @file_put_contents(self::ledgerPath($personKey), $payload, LOCK_EX);
    }

    private static function ledgerPath(string $personKey): string
    {
        $safe = preg_replace('/[^a-z0-9_-]/', '', self::normalizePersonKey($personKey)) ?: 'anon';
        return self::quotaDir() . '/person-' . $safe . '.json';
    }

    private static function cookieUsed(string $personKey): int
    {
        $raw = isset($_COOKIE[self::COOKIE_NAME]) ? (string) $_COOKIE[self::COOKIE_NAME] : '';
        if ($raw === '') {
            return 0;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return 0;
        }

        $storedKey = self::normalizePersonKey((string) ($data['k'] ?? ''));
        if ($storedKey !== $personKey) {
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
        // Skip person ledger files if somehow matched.
        if (isset($data['bonus']) && isset($data['person_key']) && !isset($data['visitor_id'])) {
            // Could be ledger — ignore here (read via readLedger).
            if (!str_contains(basename($path), 'person-')) {
                // old visitor file shape has used only
            }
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
