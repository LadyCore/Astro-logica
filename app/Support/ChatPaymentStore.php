<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Idempotent paid-credit ledger for Mercado Pago (and emergency admin credits).
 * Files live under storage/cache/chat-payments/ (Hostinger-friendly JSON).
 */
final class ChatPaymentStore
{
    /**
     * Credit a pack once per payment_id. Safe to call from webhook + return URL.
     *
     * @param array<string, mixed> $meta
     * @return array{ok:bool, credited:bool, record:?array<string, mixed>, error:?string}
     */
    public static function creditPayment(
        string $paymentId,
        string $personKey,
        int $packQueries,
        array $meta = [],
    ): array {
        $paymentId = self::safePaymentId($paymentId);
        if ($paymentId === '') {
            return ['ok' => false, 'credited' => false, 'record' => null, 'error' => 'missing_payment_id'];
        }

        $personKey = ChatQuota::normalizePersonKey($personKey);
        $packQueries = max(1, min(30, $packQueries));

        $existing = self::find($paymentId);
        if ($existing !== null) {
            // Already processed — idempotent success.
            ChatQuota::syncBonusFromPayments($personKey);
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
            'person_key' => $personKey,
            'visitor_id' => self::safeId((string) ($meta['visitor_id'] ?? '')),
            'pack_queries' => $packQueries,
            'preference_id' => (string) ($meta['preference_id'] ?? ''),
            'mp_status' => (string) ($meta['mp_status'] ?? ''),
            'external_reference' => (string) ($meta['external_reference'] ?? ''),
            'created_at' => time(),
            'credited_at' => time(),
        ];
        self::writeRecord($record);
        ChatQuota::syncBonusFromPayments($personKey);

        return ['ok' => true, 'credited' => true, 'record' => $record, 'error' => null];
    }

    /**
     * Emergency admin credit (no Mercado Pago payment). Always creates a new unique id.
     *
     * @return array{ok:bool, credited:bool, record:?array<string, mixed>, error:?string}
     */
    public static function adminCredit(string $personNameOrKey, int $packQueries): array
    {
        $personKey = ChatQuota::normalizePersonKey($personNameOrKey);
        if ($personKey === '' || $personKey === 'anon') {
            return ['ok' => false, 'credited' => false, 'record' => null, 'error' => 'missing_person'];
        }

        $paymentId = 'admin-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));

        return self::creditPayment($paymentId, $personKey, $packQueries, [
            'source' => 'admin',
            'mp_status' => 'admin_manual',
        ]);
    }

    /**
     * Sum of credited pack queries for a person (name fingerprint).
     */
    public static function bonusForPerson(string $personKey): int
    {
        $personKey = ChatQuota::normalizePersonKey($personKey);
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
            if (!is_array($data)) {
                continue;
            }
            if (($data['status'] ?? '') !== 'credited') {
                continue;
            }
            if (ChatQuota::normalizePersonKey((string) ($data['person_key'] ?? '')) !== $personKey) {
                continue;
            }
            $bonus += max(0, (int) ($data['pack_queries'] ?? 0));
        }

        return $bonus;
    }

    /**
     * @return array<string, mixed>|null
     */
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

    /**
     * @param array<string, mixed> $record
     */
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
        return dirname(__DIR__, 2) . '/storage/cache/chat-payments';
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
