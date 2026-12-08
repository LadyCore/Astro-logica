<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Chat pack ARS amount from USD anchor × dólar oficial (Argentina).
 *
 * Source: https://dolarapi.com/v1/dolares/oficial (no API key).
 * Uses venta (sell) rate — typical merchant conversion to ARS.
 * Caches under storage/cache/ for a short TTL; on fetch failure reuses the
 * last cached rate (even if stale) or env PACK_PRICE_ARS. Never throws.
 */
final class PackPrice
{
    private const FX_URL = 'https://dolarapi.com/v1/dolares/oficial';
    private const DEFAULT_TTL = 1800; // 30 minutes
    private const DEFAULT_USD = '1.25';
    private const DEFAULT_FALLBACK_ARS = '2050';
    private const CACHE_BASENAME = 'dolar-oficial.json';

    /**
     * @param array<string, mixed> $config Full app config (uses chat_pack).
     * @return array{
     *   price_usd:string,
     *   price_ars:string,
     *   currency:string,
     *   official_rate:?float,
     *   rate_source: 'live'|'cache'|'fallback',
     *   rate_updated_at:?int,
     *   fx_label:string
     * }
     */
    public static function resolve(array $config): array
    {
        $pack = is_array($config['chat_pack'] ?? null) ? $config['chat_pack'] : [];
        $priceUsd = self::normalizeUsd((string) ($pack['price_usd'] ?? self::DEFAULT_USD));
        $fallbackArs = self::normalizeArs((string) ($pack['price_ars'] ?? self::DEFAULT_FALLBACK_ARS));
        $currency = strtoupper(trim((string) ($pack['currency'] ?? 'ARS')));
        if ($currency === '') {
            $currency = 'ARS';
        }
        $ttl = (int) ($pack['fx_cache_seconds'] ?? self::DEFAULT_TTL);
        if ($ttl < 60) {
            $ttl = self::DEFAULT_TTL;
        }

        $rateInfo = self::officialRate($ttl);
        if ($rateInfo['rate'] !== null && $rateInfo['rate'] > 0) {
            $ars = (int) round($rateInfo['rate'] * (float) $priceUsd);
            if ($ars < 1) {
                $ars = (int) round((float) $fallbackArs);
            }

            return [
                'price_usd' => $priceUsd,
                'price_ars' => (string) $ars,
                'currency' => $currency,
                'official_rate' => $rateInfo['rate'],
                'rate_source' => $rateInfo['source'],
                'rate_updated_at' => $rateInfo['updated_at'],
                'fx_label' => 'dolarapi.com/oficial',
            ];
        }

        return [
            'price_usd' => $priceUsd,
            'price_ars' => $fallbackArs,
            'currency' => $currency,
            'official_rate' => null,
            'rate_source' => 'fallback',
            'rate_updated_at' => null,
            'fx_label' => 'env_fallback',
        ];
    }

    /**
     * @return array{rate:?float, source:'live'|'cache'|'fallback', updated_at:?int}
     */
    private static function officialRate(int $ttl): array
    {
        $fresh = self::readCache($ttl, allowExpired: false);
        if ($fresh !== null) {
            return [
                'rate' => $fresh['rate'],
                'source' => 'cache',
                'updated_at' => $fresh['fetched_at'],
            ];
        }

        $live = self::fetchLiveRate();
        if ($live !== null) {
            self::writeCache($live);

            return [
                'rate' => $live['rate'],
                'source' => 'live',
                'updated_at' => $live['fetched_at'],
            ];
        }

        $stale = self::readCache($ttl, allowExpired: true);
        if ($stale !== null) {
            return [
                'rate' => $stale['rate'],
                'source' => 'cache',
                'updated_at' => $stale['fetched_at'],
            ];
        }

        return [
            'rate' => null,
            'source' => 'fallback',
            'updated_at' => null,
        ];
    }

    /**
     * @return array{rate:float, venta:float, compra:?float, fetched_at:int, fecha_api:?string}|null
     */
    private static function fetchLiveRate(): ?array
    {
        try {
            $ch = curl_init(self::FX_URL);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json',
                    'User-Agent: Astro-logica/1.0 (+pack-price)',
                ],
            ]);
            $raw = curl_exec($ch);
            $errno = curl_errno($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno !== 0 || !is_string($raw) || $raw === '' || $http < 200 || $http >= 300) {
                return null;
            }

            $data = json_decode($raw, true);
            if (!is_array($data)) {
                return null;
            }

            // Prefer venta (sell) for ARS charging; fall back to compra / promedio.
            $venta = self::positiveFloat($data['venta'] ?? null);
            $compra = self::positiveFloat($data['compra'] ?? null);
            $rate = $venta;
            if ($rate === null && $compra !== null) {
                $rate = $compra;
            }
            if ($rate === null) {
                return null;
            }

            return [
                'rate' => $rate,
                'venta' => $venta ?? $rate,
                'compra' => $compra,
                'fetched_at' => time(),
                'fecha_api' => is_string($data['fechaActualizacion'] ?? null)
                    ? (string) $data['fechaActualizacion']
                    : null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{rate:float, venta:float, compra:?float, fetched_at:int, fecha_api:?string}|null
     */
    private static function readCache(int $ttl, bool $allowExpired): ?array
    {
        $path = self::cachePath();
        if (!is_readable($path)) {
            return null;
        }
        try {
            $raw = file_get_contents($path);
            if (!is_string($raw) || $raw === '') {
                return null;
            }
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                return null;
            }
            $rate = self::positiveFloat($data['rate'] ?? $data['venta'] ?? null);
            $fetchedAt = (int) ($data['fetched_at'] ?? 0);
            if ($rate === null || $fetchedAt <= 0) {
                return null;
            }
            if (!$allowExpired && (time() - $fetchedAt) > $ttl) {
                return null;
            }

            return [
                'rate' => $rate,
                'venta' => self::positiveFloat($data['venta'] ?? null) ?? $rate,
                'compra' => self::positiveFloat($data['compra'] ?? null),
                'fetched_at' => $fetchedAt,
                'fecha_api' => is_string($data['fecha_api'] ?? null) ? (string) $data['fecha_api'] : null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array{rate:float, venta:float, compra:?float, fetched_at:int, fecha_api:?string} $payload
     */
    private static function writeCache(array $payload): void
    {
        try {
            $dir = self::cacheDir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $json = json_encode([
                'rate' => $payload['rate'],
                'venta' => $payload['venta'],
                'compra' => $payload['compra'],
                'fetched_at' => $payload['fetched_at'],
                'fecha_api' => $payload['fecha_api'],
                'source' => 'dolarapi.com/v1/dolares/oficial',
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            @file_put_contents(self::cachePath(), $json, LOCK_EX);
        } catch (\Throwable) {
            // Cache write failures must never break checkout.
        }
    }

    private static function cacheDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache';
    }

    private static function cachePath(): string
    {
        return self::cacheDir() . '/' . self::CACHE_BASENAME;
    }

    private static function normalizeUsd(string $value): string
    {
        $value = trim($value);
        if ($value === '' || !is_numeric($value) || (float) $value <= 0) {
            return self::DEFAULT_USD;
        }

        return rtrim(rtrim(sprintf('%.4f', (float) $value), '0'), '.') ?: self::DEFAULT_USD;
    }

    private static function normalizeArs(string $value): string
    {
        $value = trim($value);
        if ($value === '' || !is_numeric($value) || (float) $value <= 0) {
            return self::DEFAULT_FALLBACK_ARS;
        }

        return (string) max(1, (int) round((float) $value));
    }

    private static function positiveFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        $n = (float) $value;

        return $n > 0 ? $n : null;
    }
}
