<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Soft personalized-horoscope limit per device (no login).
 *
 * 1 free calculation, then paid unlocks (1 credit each) at chat-pack price.
 * Cookie + localStorage fingerprint + server JSON under storage/cache/horoscope-quota/.
 */
final class HoroscopeQuota
{
    public const FREE_CALCS = 1;
    public const COOKIE_NAME = 'astro_horoscope_quota';
    public const VID_COOKIE = 'astro_horoscope_vid';
    public const PRODUCT = 'personalized_horoscope';

    private const TTL_SECONDS = 60 * 60 * 24 * 365;

    /**
     * @return array{
     *   used:int,
     *   remaining:int,
     *   limited:bool,
     *   visitor_id:string,
     *   device_key:string,
     *   limit:int,
     *   bonus:int,
     *   free:int
     * }
     */
    public static function status(?string $fingerprint = null): array
    {
        $deviceKey = self::deviceKey($fingerprint);
        $visitorId = self::visitorId($fingerprint);
        $ledger = self::readLedger($deviceKey);

        $bonus = max(
            (int) ($ledger['bonus'] ?? 0),
            HoroscopePaymentStore::bonusForDevice($deviceKey),
        );
        $limit = self::FREE_CALCS + max(0, $bonus);

        $cookieUsed = self::cookieUsed($deviceKey);
        $ledgerUsed = max(0, (int) ($ledger['used'] ?? 0));
        $used = max(0, max($cookieUsed, $ledgerUsed));
        $remaining = max(0, $limit - $used);

        return [
            'used' => $used,
            'remaining' => $remaining,
            'limited' => $remaining <= 0,
            'visitor_id' => $visitorId,
            'device_key' => $deviceKey,
            'limit' => $limit,
            'bonus' => max(0, $bonus),
            'free' => self::FREE_CALCS,
        ];
    }

    /**
     * @return array{
     *   used:int,
     *   remaining:int,
     *   limited:bool,
     *   visitor_id:string,
     *   device_key:string,
     *   limit:int,
     *   bonus:int,
     *   free:int
     * }
     */
    public static function consume(?string $fingerprint = null): array
    {
        $status = self::status($fingerprint);
        if ($status['limited']) {
            return $status;
        }

        $used = $status['used'] + 1;
        self::persistUsed($status['device_key'], $used, $status['bonus']);

        $remaining = max(0, $status['limit'] - $used);

        return [
            'used' => $used,
            'remaining' => $remaining,
            'limited' => $remaining <= 0,
            'visitor_id' => $status['visitor_id'],
            'device_key' => $status['device_key'],
            'limit' => $status['limit'],
            'bonus' => $status['bonus'],
            'free' => self::FREE_CALCS,
        ];
    }

    /**
     * @return array{
     *   used:int,
     *   remaining:int,
     *   limited:bool,
     *   visitor_id:string,
     *   device_key:string,
     *   limit:int,
     *   bonus:int,
     *   free:int
     * }
     */
    public static function syncBonusFromPayments(string $deviceKey): array
    {
        $deviceKey = self::normalizeDeviceKey($deviceKey);
        $ledger = self::readLedger($deviceKey);
        $fromPayments = HoroscopePaymentStore::bonusForDevice($deviceKey);
        $bonus = max(0, (int) ($ledger['bonus'] ?? 0), $fromPayments);
        $used = max(0, (int) ($ledger['used'] ?? 0));
        self::writeLedger($deviceKey, $used, $bonus);

        return self::status($deviceKey);
    }

    /**
     * Same public pack pricing as chat (USD 1.25 × dólar oficial).
     *
     * @param array<string, mixed> $config
     * @return array{
     *   enabled:bool,
     *   unlocks:int,
     *   price_usd:string,
     *   price_ars:string,
     *   currency:string,
     *   contact_email:string,
     *   public_key:string,
     *   official_rate:?float,
     *   rate_source:string,
     *   fx_tracks_oficial:bool,
     *   product:string
     * }
     */
    public static function packPublicConfig(array $config): array
    {
        $base = ChatQuota::packPublicConfig($config);

        return [
            'enabled' => (bool) ($base['enabled'] ?? false),
            'unlocks' => 1,
            'price_usd' => (string) ($base['price_usd'] ?? '1.25'),
            'price_ars' => (string) ($base['price_ars'] ?? '2050'),
            'currency' => (string) ($base['currency'] ?? 'ARS'),
            'contact_email' => (string) ($base['contact_email'] ?? 'astro.logica.uge@gmail.com'),
            'public_key' => (string) ($base['public_key'] ?? ''),
            'official_rate' => $base['official_rate'] ?? null,
            'rate_source' => (string) ($base['rate_source'] ?? 'fallback'),
            'fx_tracks_oficial' => (bool) ($base['fx_tracks_oficial'] ?? false),
            'product' => self::PRODUCT,
        ];
    }

    public static function deviceKey(?string $fingerprint): string
    {
        $fp = is_string($fingerprint) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $fingerprint) : '';
        $fp = is_string($fp) ? substr($fp, 0, 64) : '';
        if ($fp !== '') {
            return 'fp_' . $fp;
        }

        $cookieId = isset($_COOKIE[self::VID_COOKIE]) ? (string) $_COOKIE[self::VID_COOKIE] : '';
        if ($cookieId === '' || !preg_match('/^[a-f0-9]{16,40}$/', $cookieId)) {
            $cookieId = bin2hex(random_bytes(12));
            if (!headers_sent()) {
                setcookie(self::VID_COOKIE, $cookieId, [
                    'expires' => time() + self::TTL_SECONDS,
                    'path' => '/',
                    'secure' => false,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            $_COOKIE[self::VID_COOKIE] = $cookieId;
        }

        return 'vid_' . $cookieId;
    }

    public static function visitorId(?string $fingerprint): string
    {
        return self::deviceKey($fingerprint);
    }

    public static function normalizeDeviceKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return 'anon';
        }
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $key) ?? '';
        $safe = substr($safe, 0, 80);

        return $safe !== '' ? $safe : 'anon';
    }

    private static function persistUsed(string $deviceKey, int $used, int $bonus): void
    {
        $used = max(0, $used);
        self::writeCookie($deviceKey, $used);
        self::writeLedger($deviceKey, $used, max(0, $bonus));
    }

    /**
     * @return array{device_key:string, used:int, bonus:int, updated_at:int}
     */
    private static function readLedger(string $deviceKey): array
    {
        $deviceKey = self::normalizeDeviceKey($deviceKey);
        $path = self::ledgerPath($deviceKey);
        if (!is_readable($path)) {
            return [
                'device_key' => $deviceKey,
                'used' => 0,
                'bonus' => 0,
                'updated_at' => 0,
            ];
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return [
                'device_key' => $deviceKey,
                'used' => 0,
                'bonus' => 0,
                'updated_at' => 0,
            ];
        }

        return [
            'device_key' => $deviceKey,
            'used' => max(0, (int) ($data['used'] ?? 0)),
            'bonus' => max(0, (int) ($data['bonus'] ?? 0)),
            'updated_at' => (int) ($data['updated_at'] ?? 0),
        ];
    }

    private static function writeLedger(string $deviceKey, int $used, int $bonus): void
    {
        $deviceKey = self::normalizeDeviceKey($deviceKey);
        $dir = self::quotaDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = json_encode([
            'device_key' => $deviceKey,
            'used' => max(0, $used),
            'bonus' => max(0, $bonus),
            'updated_at' => time(),
        ], JSON_THROW_ON_ERROR);
        @file_put_contents(self::ledgerPath($deviceKey), $payload, LOCK_EX);
    }

    private static function ledgerPath(string $deviceKey): string
    {
        $safe = self::normalizeDeviceKey($deviceKey);

        return self::quotaDir() . '/device-' . $safe . '.json';
    }

    private static function cookieUsed(string $deviceKey): int
    {
        $raw = isset($_COOKIE[self::COOKIE_NAME]) ? (string) $_COOKIE[self::COOKIE_NAME] : '';
        if ($raw === '') {
            return 0;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return 0;
        }
        $storedKey = self::normalizeDeviceKey((string) ($data['k'] ?? ''));
        if ($storedKey !== self::normalizeDeviceKey($deviceKey)) {
            return 0;
        }

        return max(0, (int) ($data['u'] ?? 0));
    }

    private static function writeCookie(string $deviceKey, int $used): void
    {
        $payload = json_encode([
            'k' => self::normalizeDeviceKey($deviceKey),
            'u' => max(0, $used),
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
        }
    }

    private static function quotaDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/horoscope-quota';
    }
}
