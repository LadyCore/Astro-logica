<?php

declare(strict_types=1);

namespace App\Support;

/**
 * JSON-file redeem codes for bank-transfer chat packs (Hostinger-friendly).
 * Pending codes are created when free queries run out; Euge marks them paid
 * via the admin page /admin/desbloquear.
 */
final class ChatUnlockStore
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Ensure a pending redeem code exists for this person/visitor.
     *
     * @return array{
     *   code:string,
     *   status:string,
     *   person_key:string,
     *   visitor_id:string,
     *   pack_queries:int,
     *   created_at:int,
     *   paid_at:?int
     * }
     */
    public static function ensurePending(
        string $visitorId,
        string $personKey,
        ?string $fingerprint,
        int $packQueries,
    ): array {
        $personKey = ChatQuota::normalizePersonKey($personKey);
        $visitorId = self::safeId($visitorId);
        $packQueries = max(1, min(30, $packQueries));

        $existing = self::findPendingFor($visitorId, $personKey);
        if ($existing !== null) {
            return $existing;
        }

        $code = self::generateUniqueCode();
        $record = [
            'code' => $code,
            'status' => 'pending',
            'person_key' => $personKey,
            'visitor_id' => $visitorId,
            'fingerprint' => self::safeFingerprint($fingerprint),
            'pack_queries' => $packQueries,
            'created_at' => time(),
            'paid_at' => null,
        ];
        self::writeRecord($record);

        return $record;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $code): ?array
    {
        $code = self::normalizeCode($code);
        if ($code === '') {
            return null;
        }
        $path = self::filePath($code);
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
     * Mark a pending code as paid and return the updated record.
     *
     * @return array{ok:bool, record:?array<string, mixed>, error:?string}
     */
    public static function markPaid(string $code): array
    {
        $record = self::find($code);
        if ($record === null) {
            return ['ok' => false, 'record' => null, 'error' => 'not_found'];
        }

        $status = (string) ($record['status'] ?? '');
        if ($status === 'paid') {
            return ['ok' => true, 'record' => $record, 'error' => 'already_paid'];
        }
        if ($status !== 'pending') {
            return ['ok' => false, 'record' => $record, 'error' => 'invalid_status'];
        }

        $record['status'] = 'paid';
        $record['paid_at'] = time();
        self::writeRecord($record);

        // Sync person ledger from paid codes (name-scoped; survives fingerprint mismatch).
        $personKey = ChatQuota::normalizePersonKey((string) ($record['person_key'] ?? ''));
        ChatQuota::syncBonusFromPaidCodes($personKey);

        return ['ok' => true, 'record' => $record, 'error' => null];
    }

    /**
     * Sum of paid pack queries for a person (name fingerprint).
     * Intentionally ignores visitor_id so admin Activar applies on refresh.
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
            if (($data['status'] ?? '') !== 'paid') {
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
     * @deprecated Use bonusForPerson — visitor_id matching broke refresh after admin Activar.
     */
    public static function bonusFor(string $visitorId, string $personKey): int
    {
        return self::bonusForPerson($personKey);
    }

    public static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));
        $code = preg_replace('/[^A-Z0-9]/', '', $code) ?? '';
        return substr($code, 0, 12);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findPendingFor(string $visitorId, string $personKey): ?array
    {
        $dir = self::storeDir();
        if (!is_dir($dir)) {
            return null;
        }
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
            if (($data['status'] ?? '') !== 'pending') {
                continue;
            }
            if ((string) ($data['visitor_id'] ?? '') !== $visitorId) {
                continue;
            }
            if (ChatQuota::normalizePersonKey((string) ($data['person_key'] ?? '')) !== $personKey) {
                continue;
            }
            return $data;
        }

        return null;
    }

    private static function generateUniqueCode(): string
    {
        for ($attempt = 0; $attempt < 24; $attempt++) {
            $code = self::randomCode(6);
            if (!is_readable(self::filePath($code))) {
                return $code;
            }
        }

        return self::randomCode(8);
    }

    private static function randomCode(int $length): string
    {
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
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
        $code = self::normalizeCode((string) ($record['code'] ?? ''));
        if ($code === '') {
            throw new \InvalidArgumentException('Missing unlock code');
        }
        $record['code'] = $code;
        $payload = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        @file_put_contents(self::filePath($code), $payload, LOCK_EX);
    }

    private static function storeDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/chat-unlocks';
    }

    private static function filePath(string $code): string
    {
        return self::storeDir() . '/' . self::normalizeCode($code) . '.json';
    }

    private static function safeId(string $id): string
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';
        return $id !== '' ? substr($id, 0, 120) : 'anon';
    }

    private static function safeFingerprint(?string $fingerprint): string
    {
        $fp = is_string($fingerprint) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $fingerprint) : '';
        return is_string($fp) ? substr($fp, 0, 64) : '';
    }
}
