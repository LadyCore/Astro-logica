<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Idempotent paid unlock ledger for personalized horoscope (Mercado Pago).
 * Files live under storage/cache/horoscope-payments/ (Hostinger-friendly JSON).
 */
final class HoroscopePaymentStore
{
    /**
     * Credit one (or more) personalized-horoscope unlocks once per payment_id.
     *
     * @param array<string, mixed> $meta
     * @return array{ok:bool, credited:bool, record:?array<string, mixed>, error:?string}
     */
    public static function creditPayment(
        string $paymentId,
        string $deviceKey,
        int $unlocks = 1,
        array $meta = [],
    ): array {
        $paymentId = self::safePaymentId($paymentId);
        if ($paymentId === '') {
            return ['ok' => false, 'credited' => false, 'record' => null, 'error' => 'missing_payment_id'];
        }

        $deviceKey = HoroscopeQuota::normalizeDeviceKey($deviceKey);
        $unlocks = max(1, min(10, $unlocks));

        $existing = self::find($paymentId);
        if ($existing !== null) {
            HoroscopeQuota::syncBonusFromPayments($deviceKey);

            return [
                'ok' => true,
                'credited' => false,
                'record' => $existing,
                'error' => 'already_credited',
            ];
        }

        $record = [
            'payment_id' => $paymentId,
            'source' => (string) ($meta['source'] ?? 'mercadopago'),
            'status' => 'credited',
            'product' => HoroscopeQuota::PRODUCT,
            'device_key' => $deviceKey,
            'visitor_id' => self::safeId((string) ($meta['visitor_id'] ?? $deviceKey)),
            'unlocks' => $unlocks,
            'preference_id' => (string) ($meta['preference_id'] ?? ''),
            'mp_status' => (string) ($meta['mp_status'] ?? ''),
            'external_reference' => (string) ($meta['external_reference'] ?? ''),
            'created_at' => time(),
            'credited_at' => time(),
        ];
        self::writeRecord($record);
        HoroscopeQuota::syncBonusFromPayments($deviceKey);

        return ['ok' => true, 'credited' => true, 'record' => $record, 'error' => null];
    }

    public static function bonusForDevice(string $deviceKey): int
    {
        $deviceKey = HoroscopeQuota::normalizeDeviceKey($deviceKey);
        $dir = self::storeDir();
        if (!is_dir($dir)) {
            return 0;
        }

        $bonus = 0;
        $files = glob($dir . '/*.json') ?: [];
        foreach ($files as $path) {
            $raw = @file_get_contents($path);
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            $data = json_decode($raw, true);
            if (!is_array($data) || ($data['status'] ?? '') !== 'credited') {
                continue;
            }
            if (HoroscopeQuota::normalizeDeviceKey((string) ($data['device_key'] ?? '')) !== $deviceKey) {
                continue;
            }
            $bonus += max(0, (int) ($data['unlocks'] ?? 1));
        }

        return $bonus;
    }

    /** @return array<string, mixed>|null */
    public static function find(string $paymentId): ?array
    {
        $paymentId = self::safePaymentId($paymentId);
        if ($paymentId === '') {
            return null;
        }
        $path = self::filePath($paymentId);
        if (!is_readable($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : null;
    }

    /** @param array<string, mixed> $record */
    private static function writeRecord(array $record): void
    {
        $dir = self::storeDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $paymentId = self::safePaymentId((string) ($record['payment_id'] ?? ''));
        if ($paymentId === '') {
            throw new \InvalidArgumentException('Missing payment_id');
        }
        $record['payment_id'] = $paymentId;
        $payload = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        @file_put_contents(self::filePath($paymentId), $payload, LOCK_EX);
    }

    private static function storeDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/horoscope-payments';
    }

    private static function filePath(string $paymentId): string
    {
        return self::storeDir() . '/' . self::safePaymentId($paymentId) . '.json';
    }

    private static function safePaymentId(string $id): string
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($id)) ?? '';

        return $id !== '' ? substr($id, 0, 80) : '';
    }

    private static function safeId(string $id): string
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';

        return $id !== '' ? substr($id, 0, 120) : '';
    }
}
