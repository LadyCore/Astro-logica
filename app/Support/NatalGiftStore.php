<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Monthly natal-chart gift: winner selection + email capture.
 *
 * Hostinger-friendly JSON under storage/cache/natal-gift/.
 * Does not call FreeAstroAPI and does not send mail or PDFs.
 *
 * Rules (calendar month in America/Argentina/Buenos_Aires):
 * - The very first successful natal calculation on the site wins.
 * - After that, the first natal calculation of each month wins.
 * - One later natal calculation that same month wins at random.
 *   Later calculations are chosen by reservoir sampling, with no upper cap,
 *   so any later calculation can win and a month with at least one later
 *   calculation always has a random winner.
 *
 * Preview mode records claims in preview.json and never mutates the real ledger.
 */
final class NatalGiftStore
{
    public const TIMEZONE = 'America/Argentina/Buenos_Aires';
    public const MAX_EMAIL = 120;

    private static ?string $dirOverride = null;

    /** @var callable(int,int):int|null */
    private static $rng = null;

    public static function setDirectory(?string $dir): void
    {
        self::$dirOverride = $dir;
    }

    /**
     * Test hook. Pass null to restore random_int().
     *
     * @param callable(int,int):int|null $rng
     */
    public static function setRng(?callable $rng): void
    {
        self::$rng = $rng;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function previewEnabled(array $config): bool
    {
        $gift = is_array($config['natal_gift'] ?? null) ? $config['natal_gift'] : [];
        return !empty($gift['preview']);
    }

    /**
     * Record a successful natal calculation and decide whether this visitor won.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $form
     * @return array{win_id:string, claim_token:string, kinds:list<string>, preview:bool, month:string}|null
     */
    public static function considerSuccessfulNatal(array $config, array $form): ?array
    {
        $birth = self::birthSnapshot($form);
        if (self::previewEnabled($config)) {
            return self::openPreviewWin($birth);
        }

        return self::withLock(self::statePath(), function () use ($config, $birth): ?array {
            $state = self::readJson(self::statePath(), self::emptyState());
            $now = self::now($config);
            $month = $now->format('Y-m');
            $monthState = self::monthState($state, $month, $config);

            self::lockFinishedMonths($state, $month);

            $monthState['calc_count'] = (int) $monthState['calc_count'] + 1;

            $kinds = [];
            if (($state['lifetime_first_win_id'] ?? null) === null) {
                $kinds[] = 'lifetime_first';
            }
            if (($monthState['first_win_id'] ?? null) === null) {
                $kinds[] = 'month_first';
            } elseif (empty($monthState['random_locked'])) {
                $monthState['later_count'] = (int) $monthState['later_count'] + 1;
                $laterCount = (int) $monthState['later_count'];
                // Reservoir sampling: the k-th later calc becomes the winner with probability 1/k.
                // The first later calc always seeds the winner, so a month with any later
                // calculation always has a random gift, and later calcs (including after #12) can take it.
                if ($laterCount === 1 || self::drawInt(1, $laterCount) === 1) {
                    $kinds[] = 'month_random';
                }
            }

            $win = null;
            if ($kinds !== []) {
                $win = self::makeWin($kinds, $month, $birth, false);
                $state['wins'][$win['id']] = $win;
                if (in_array('lifetime_first', $kinds, true)) {
                    $state['lifetime_first_win_id'] = $win['id'];
                }
                if (in_array('month_first', $kinds, true)) {
                    $monthState['first_win_id'] = $win['id'];
                }
                if (in_array('month_random', $kinds, true)) {
                    $monthState['random_win_id'] = $win['id'];
                }
            }

            $state['months'][$month] = $monthState;
            $state['updated_at'] = time();
            self::writeJson(self::statePath(), $state);

            if ($win === null) {
                return null;
            }

            return [
                'win_id' => $win['id'],
                'claim_token' => $win['claim_token'],
                'kinds' => $kinds,
                'preview' => false,
                'month' => $month,
            ];
        });
    }

    /**
     * @return array{ok:bool, error:?string}
     */
    public static function saveEmail(string $claimToken, string $email): array
    {
        $email = self::normalizeEmail($email);
        if ($email === null) {
            return ['ok' => false, 'error' => 'email'];
        }
        $token = self::normalizeToken($claimToken);
        if ($token === '') {
            return ['ok' => false, 'error' => 'token'];
        }

        $previewSaved = self::withLock(self::previewPath(), function () use ($token, $email): ?bool {
            $preview = self::readJson(self::previewPath(), ['wins' => []]);
            $wins = is_array($preview['wins'] ?? null) ? $preview['wins'] : [];
            foreach ($wins as $id => $row) {
                if (!is_array($row)) {
                    continue;
                }
                if (self::normalizeToken((string) ($row['claim_token'] ?? '')) !== $token) {
                    continue;
                }
                $row['email'] = $email;
                $row['email_at'] = time();
                $wins[$id] = $row;
                $preview['wins'] = $wins;
                $preview['updated_at'] = time();
                self::writeJson(self::previewPath(), $preview);
                return true;
            }
            return null;
        });
        if ($previewSaved === true) {
            return ['ok' => true, 'error' => null];
        }

        $saved = self::withLock(self::statePath(), function () use ($token, $email): bool {
            $state = self::readJson(self::statePath(), self::emptyState());
            $wins = is_array($state['wins'] ?? null) ? $state['wins'] : [];
            foreach ($wins as $id => $row) {
                if (!is_array($row)) {
                    continue;
                }
                if (self::normalizeToken((string) ($row['claim_token'] ?? '')) !== $token) {
                    continue;
                }
                $row['email'] = $email;
                $row['email_at'] = time();
                $wins[$id] = $row;
                $state['wins'] = $wins;
                $state['updated_at'] = time();
                self::writeJson(self::statePath(), $state);
                return true;
            }
            return false;
        });

        return $saved
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => 'token'];
    }

    /**
     * Snapshot of the real ledger (tests / smoke). Never includes claim tokens in UI.
     *
     * @return array<string, mixed>
     */
    public static function readState(): array
    {
        return self::readJson(self::statePath(), self::emptyState());
    }

    /**
     * @return array<string, mixed>
     */
    public static function readPreview(): array
    {
        return self::readJson(self::previewPath(), ['wins' => []]);
    }

    public static function resetForTests(): void
    {
        self::$rng = null;
        foreach ([self::statePath(), self::previewPath(), self::lockPath(self::statePath()), self::lockPath(self::previewPath())] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * @param array<string, mixed> $form
     * @return array<string, mixed>
     */
    public static function birthSnapshot(array $form): array
    {
        return [
            'name' => mb_substr(trim((string) ($form['name'] ?? '')), 0, 80),
            'year' => (int) ($form['year'] ?? 0),
            'month' => (int) ($form['month'] ?? 0),
            'day' => (int) ($form['day'] ?? 0),
            'hour' => (int) ($form['hour'] ?? 0),
            'minute' => (int) ($form['minute'] ?? 0),
            'time_known' => !empty($form['time_known']),
            'city' => mb_substr(trim((string) ($form['city'] ?? '')), 0, 80),
            'lat' => (float) ($form['lat'] ?? 0),
            'lng' => (float) ($form['lng'] ?? 0),
            'tz_str' => mb_substr(trim((string) ($form['tz_str'] ?? self::TIMEZONE)), 0, 64),
        ];
    }

    public static function normalizeEmail(string $email): ?string
    {
        $email = trim($email);
        if ($email === '' || mb_strlen($email) > self::MAX_EMAIL) {
            return null;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return $email;
    }

    /**
     * @param array<string, mixed> $birth
     * @return array{win_id:string, claim_token:string, kinds:list<string>, preview:bool, month:string}
     */
    private static function openPreviewWin(array $birth): array
    {
        return self::withLock(self::previewPath(), function () use ($birth): array {
            $preview = self::readJson(self::previewPath(), ['wins' => []]);
            $month = (new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE)))->format('Y-m');
            $win = self::makeWin(['preview'], $month, $birth, true);
            $wins = is_array($preview['wins'] ?? null) ? $preview['wins'] : [];
            $wins[$win['id']] = $win;
            // Keep the preview file small.
            if (count($wins) > 40) {
                $wins = array_slice($wins, -40, 40, true);
            }
            $preview['wins'] = $wins;
            $preview['updated_at'] = time();
            self::writeJson(self::previewPath(), $preview);

            return [
                'win_id' => $win['id'],
                'claim_token' => $win['claim_token'],
                'kinds' => ['preview'],
                'preview' => true,
                'month' => $month,
            ];
        });
    }

    /**
     * @param list<string> $kinds
     * @param array<string, mixed> $birth
     * @return array<string, mixed>
     */
    private static function makeWin(array $kinds, string $month, array $birth, bool $preview): array
    {
        return [
            'id' => bin2hex(random_bytes(8)),
            'claim_token' => bin2hex(random_bytes(16)),
            'kinds' => $kinds,
            'month' => $month,
            'created_at' => time(),
            'email' => null,
            'email_at' => null,
            'preview' => $preview,
            'birth' => $birth,
        ];
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $config
     * @return array{calc_count:int, later_count:int, first_win_id:?string, random_win_id:?string, random_locked:bool}
     */
    private static function monthState(array $state, string $month, array $config): array
    {
        unset($config);
        $existing = $state['months'][$month] ?? null;
        if (is_array($existing) && isset($existing['calc_count'])) {
            $calcCount = max(0, (int) $existing['calc_count']);
            $laterCount = isset($existing['later_count'])
                ? max(0, (int) $existing['later_count'])
                : max(0, $calcCount - 1);
            $randomWin = isset($existing['random_win_id']) && is_string($existing['random_win_id'])
                ? $existing['random_win_id']
                : null;
            // Old ledgers drew a capped index. If that gift was never awarded, keep the
            // month open so reservoir sampling can still award a later calculation.
            $locked = !empty($existing['random_locked']);
            if (!$locked && isset($existing['random_target']) && $randomWin !== null && !isset($existing['later_count'])) {
                $locked = true;
            }

            return [
                'calc_count' => $calcCount,
                'later_count' => $laterCount,
                'first_win_id' => isset($existing['first_win_id']) && is_string($existing['first_win_id'])
                    ? $existing['first_win_id']
                    : null,
                'random_win_id' => $randomWin,
                'random_locked' => $locked,
            ];
        }

        return [
            'calc_count' => 0,
            'later_count' => 0,
            'first_win_id' => null,
            'random_win_id' => null,
            'random_locked' => false,
        ];
    }

    /**
     * When the calendar month changes, lock the previous month's random winner.
     *
     * @param array<string, mixed> $state
     */
    private static function lockFinishedMonths(array &$state, string $currentMonth): void
    {
        if (!is_array($state['months'] ?? null)) {
            return;
        }
        foreach ($state['months'] as $key => $row) {
            if (!is_string($key) || $key === $currentMonth || !is_array($row)) {
                continue;
            }
            $row['random_locked'] = true;
            $state['months'][$key] = $row;
        }
    }

    private static function drawInt(int $min, int $max): int
    {
        if (self::$rng !== null) {
            return (int) (self::$rng)($min, $max);
        }
        return random_int($min, $max);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function now(array $config): \DateTimeImmutable
    {
        $tz = (string) ($config['timezone'] ?? self::TIMEZONE);
        try {
            return new \DateTimeImmutable('now', new \DateTimeZone($tz !== '' ? $tz : self::TIMEZONE));
        } catch (\Throwable) {
            return new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function emptyState(): array
    {
        return [
            'lifetime_first_win_id' => null,
            'months' => [],
            'wins' => [],
            'updated_at' => 0,
        ];
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private static function withLock(string $dataPath, callable $fn): mixed
    {
        $dir = self::storeDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $lockPath = self::lockPath($dataPath);
        $fh = @fopen($lockPath, 'c+');
        if ($fh === false) {
            return $fn();
        }
        try {
            flock($fh, LOCK_EX);
            return $fn();
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /**
     * @param array<string, mixed> $fallback
     * @return array<string, mixed>
     */
    private static function readJson(string $path, array $fallback): array
    {
        if (!is_readable($path)) {
            return $fallback;
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        return is_array($data) ? $data : $fallback;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function writeJson(string $path, array $data): void
    {
        $dir = self::storeDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        @file_put_contents($path, $payload, LOCK_EX);
    }

    private static function normalizeToken(string $token): string
    {
        $token = strtolower(trim($token));
        return preg_match('/^[a-f0-9]{16,64}$/', $token) === 1 ? $token : '';
    }

    private static function storeDir(): string
    {
        if (is_string(self::$dirOverride) && self::$dirOverride !== '') {
            return self::$dirOverride;
        }
        return dirname(__DIR__, 2) . '/storage/cache/natal-gift';
    }

    private static function statePath(): string
    {
        return self::storeDir() . '/state.json';
    }

    private static function previewPath(): string
    {
        return self::storeDir() . '/preview.json';
    }

    private static function lockPath(string $dataPath): string
    {
        return $dataPath . '.lock';
    }
}
