<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\ChatQuota;
use App\Support\MercadoPagoClient;

/**
 * Server-side proxy for FreeAstroAPI Hosted Western AI Chat.
 * Keeps FREE_ASTRO_API_KEY off the browser.
 */
final class ChatController extends Controller
{
    /**
     * Create a Mercado Pago Checkout Pro preference when free queries are exhausted.
     * POST /api/chat/pack  { fingerprint?, profile?: { name } | person_name? }
     */
    public function pack(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(405, ['error' => true, 'message' => $this->t('chat.method')]);
            return;
        }

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $this->json(400, ['error' => true, 'message' => $this->t('chat.bad_request')]);
            return;
        }

        $fingerprint = isset($body['fingerprint']) ? (string) $body['fingerprint'] : null;
        $personName = '';
        if (is_array($body['profile'] ?? null)) {
            $personName = (string) ($body['profile']['name'] ?? '');
        }
        if ($personName === '' && isset($body['person_name'])) {
            $personName = (string) $body['person_name'];
        }

        $quota = ChatQuota::status($fingerprint, $personName);
        $pack = ChatQuota::packPublicConfig($this->config);
        // Products tab may buy a pack before free queries run out.
        $advancePurchase = !empty($body['advance_purchase']);

        if (!$pack['enabled']) {
            $this->json(503, [
                'error' => true,
                'code' => 'pack_not_configured',
                'message' => $this->t('chat.pack.not_configured'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
            ]);
            return;
        }

        if ($advancePurchase && ($quota['person_key'] === '' || $quota['person_key'] === 'anon')) {
            $this->json(422, [
                'error' => true,
                'code' => 'person_name_required',
                'message' => $this->t('productos.chat.name_required'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
            ]);
            return;
        }

        // Already has credits (e.g. just paid) — no new checkout, unless buying from Productos.
        if (!$quota['limited'] && !$advancePurchase) {
            $this->json(200, [
                'checkout_url' => null,
                'status' => 'ok',
                'pack' => $pack,
                'quota' => $this->quotaPayload($quota),
                'limited' => false,
            ]);
            return;
        }

        $client = MercadoPagoClient::fromConfig($this->config);
        if ($client === null) {
            $this->json(503, [
                'error' => true,
                'code' => 'pack_not_configured',
                'message' => $this->t('chat.pack.not_configured'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
            ]);
            return;
        }

        $baseUrl = $this->publicBaseUrl();
        $nonce = bin2hex(random_bytes(4));
        $externalRef = 'astro|' . $quota['person_key'] . '|' . $nonce;
        $queries = (int) $pack['queries'];
        // Same ARS shown in the pay popup for this checkout response.
        $unitPrice = (float) $pack['price_ars'];
        $currency = (string) $pack['currency'];

        $resultUrl = $baseUrl . '/pago/resultado';
        $preference = $client->createPreference([
            'title' => sprintf('Astro-lógica · pack +%d consultas', $queries),
            'quantity' => 1,
            'unit_price' => $unitPrice,
            'currency_id' => $currency,
            'external_reference' => $externalRef,
            'notification_url' => $baseUrl . '/api/mercadopago/webhook',
            'back_urls' => [
                'success' => $resultUrl . '?status=success',
                'pending' => $resultUrl . '?status=pending',
                'failure' => $resultUrl . '?status=failure',
            ],
            'metadata' => [
                'person_key' => $quota['person_key'],
                'visitor_id' => $quota['visitor_id'],
                'pack_queries' => $queries,
                'price_ars' => $unitPrice,
                'price_usd' => (string) ($pack['price_usd'] ?? '1.25'),
                'rate_source' => (string) ($pack['rate_source'] ?? ''),
            ],
        ]);

        if (!$preference['ok']) {
            $this->json(502, [
                'error' => true,
                'code' => 'mp_preference_failed',
                'message' => $this->t('chat.pack.error'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
                'detail' => !empty($this->config['debug']) ? ($preference['error'] ?? null) : null,
            ]);
            return;
        }

        // Prefer sandbox URL when APP_ENV is local/testing and sandbox_init_point exists.
        $env = strtolower((string) ($this->config['env'] ?? 'local'));
        $checkoutUrl = $preference['init_point'];
        if (in_array($env, ['local', 'testing', 'test', 'sandbox'], true)
            && !empty($preference['sandbox_init_point'])
        ) {
            $checkoutUrl = $preference['sandbox_init_point'];
        }
        if ($checkoutUrl === null || $checkoutUrl === '') {
            $checkoutUrl = $preference['sandbox_init_point'] ?: $preference['init_point'];
        }

        $this->json(200, [
            'checkout_url' => $checkoutUrl,
            'preference_id' => $preference['preference_id'],
            'status' => 'checkout',
            'pack' => $pack,
            'quota' => $this->quotaPayload($quota),
            'limited' => true,
        ]);
    }

    /**
     * Refresh name-scoped quota after admin Activar (fingerprint optional).
     * POST /api/chat/quota
     */
    public function quota(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(405, ['error' => true, 'message' => $this->t('chat.method')]);
            return;
        }

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $body = [];
        }

        $fingerprint = isset($body['fingerprint']) ? (string) $body['fingerprint'] : null;
        $personName = '';
        if (is_array($body['profile'] ?? null)) {
            $personName = (string) ($body['profile']['name'] ?? '');
        }
        if ($personName === '' && isset($body['person_name'])) {
            $personName = (string) $body['person_name'];
        }

        $quota = ChatQuota::status($fingerprint, $personName);
        $this->json(200, [
            'quota' => $this->quotaPayload($quota),
            'limited' => (bool) $quota['limited'],
        ]);
    }

    public function ask(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(405, ['error' => true, 'message' => $this->t('chat.method')]);
            return;
        }

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $this->json(400, ['error' => true, 'message' => $this->t('chat.bad_request')]);
            return;
        }

        $message = trim((string) ($body['message'] ?? ''));
        if ($message === '' || mb_strlen($message) > 4000) {
            $this->json(422, ['error' => true, 'message' => $this->t('chat.message_invalid')]);
            return;
        }

        $fingerprint = isset($body['fingerprint']) ? (string) $body['fingerprint'] : null;

        $astro = new AstroService($this->config);
        if (!$astro->hasApiKey()) {
            $this->json(503, ['error' => true, 'message' => $this->t('api.missing')]);
            return;
        }

        $profile = $this->normalizeProfile(is_array($body['profile'] ?? null) ? $body['profile'] : []);
        if ($profile === null) {
            $this->json(422, ['error' => true, 'message' => $this->t('chat.profile_required')]);
            return;
        }

        // Soft free + paid pack limit scoped by normalized birth-form name.
        $personName = (string) ($profile['name'] ?? '');
        $quota = ChatQuota::status($fingerprint, $personName);
        if ($quota['limited']) {
            $pack = ChatQuota::packPublicConfig($this->config);
            $this->json(429, [
                'error' => true,
                'code' => 'chat_limit',
                'message' => $this->t('chat.limit'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
            ]);
            return;
        }

        // UI may be EN/ES; Hosted AI replies are ALWAYS Spanish (product rule).
        $conversationId = isset($body['conversation_id']) ? trim((string) $body['conversation_id']) : '';
        $conversationId = mb_substr($conversationId, 0, 120);

        $tz = (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');
        $chart = $this->normalizeChart(is_array($body['chart'] ?? null) ? $body['chart'] : []);
        $referenceDate = $this->referenceDateForChart($chart, $tz);
        $chartType = (string) ($chart['type'] ?? 'natal');
        // Hosted Western chat tools are natal/horoscope/transit/synastry — no solar-return
        // or composite tool. Thread memory + natal tools made later turns ignore our
        // injected chart context. Solar/transit/synastry/composite: stateless + context
        // every turn (relationship charts must not fall back to natal-only memory).
        $statelessChart = in_array($chartType, ['solar', 'transit', 'synastry', 'composite'], true);

        // FreeAstroAPI hosted chat defaults to natal tools from profile. For solar/transit
        // pages we inject the calculated placements + chart-type so answers match the UI.
        // Also prepends confirmed birth facts (time_known quirk) and pins Spanish.
        $apiMessage = $this->wrapMessageWithBirthContext($message, $profile, $chart);

        $payload = [
            'message' => $apiMessage,
            'memory' => $statelessChart ? 'request' : 'thread',
            'profile' => $profile,
            'locale' => 'es',
            'tone' => 'clear',
            'reference_date' => $referenceDate,
            'debug' => false,
        ];
        if (!$statelessChart && $conversationId !== '') {
            $payload['conversation_id'] = $conversationId;
        }
        if ($statelessChart) {
            $history = $this->normalizeHistory(is_array($body['history'] ?? null) ? $body['history'] : []);
            if ($history !== []) {
                $payload['history'] = $history;
            }
        }

        $idempotency = isset($body['idempotency_key'])
            ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $body['idempotency_key'])
            : null;
        $idempotency = is_string($idempotency) && $idempotency !== ''
            ? substr($idempotency, 0, 64)
            : bin2hex(random_bytes(16));

        try {
            $result = $astro->westernChat($payload, $idempotency);
        } catch (\Throwable $e) {
            $this->json(502, [
                'error' => true,
                'message' => $this->t('chat.error'),
                'detail' => !empty($this->config['debug']) ? $e->getMessage() : null,
            ]);
            return;
        }

        if (!empty($result['error'])) {
            $http = (int) ($result['http_code'] ?? 502);
            if ($http === 429) {
                $this->json(429, [
                    'error' => true,
                    'message' => $this->t('api.rate_limit'),
                ]);
                return;
            }
            $this->json($http >= 400 && $http < 600 ? $http : 502, [
                'error' => true,
                'message' => $this->t('chat.error'),
                'detail' => !empty($this->config['debug'])
                    ? (string) ($result['message'] ?? '')
                    : null,
            ]);
            return;
        }

        $reply = is_string($result['reply'] ?? null) ? (string) $result['reply'] : '';
        if ($reply === '') {
            $this->json(502, ['error' => true, 'message' => $this->t('chat.error')]);
            return;
        }

        $after = ChatQuota::consume($fingerprint, $personName);

        $this->json(200, [
            'reply' => $reply,
            // Stateless charts stay without conversation_id so natal tools cannot poison later turns.
            'conversation_id' => $statelessChart
                ? null
                : (is_string($result['conversation_id'] ?? null)
                    ? (string) $result['conversation_id']
                    : null),
            'needs_birth_data' => (bool) ($result['needs_birth_data'] ?? false),
            'quota' => $this->quotaPayload($after),
        ]);
    }

    /**
     * @param array<string, mixed> $quota
     * @return array{used:int, remaining:int, limit:int, bonus:int, free:int}
     */
    private function quotaPayload(array $quota): array
    {
        return [
            'used' => (int) ($quota['used'] ?? 0),
            'remaining' => (int) ($quota['remaining'] ?? 0),
            'limit' => (int) ($quota['limit'] ?? ChatQuota::FREE_QUERIES),
            'bonus' => (int) ($quota['bonus'] ?? 0),
            'free' => (int) ($quota['free'] ?? ChatQuota::FREE_QUERIES),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function publicBaseUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '' && !str_contains($host, "\n") && !str_contains($host, "\r")) {
            return ($https ? 'https' : 'http') . '://' . $host;
        }

        return rtrim((string) ($this->config['url'] ?? ''), '/');
    }

    /**
     * Build a FreeAstroAPI chat profile matching docs:
     * name, year/month/day, hour/minute, time_known, city, lat/lng, tz_str, house_system, zodiac_type.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function normalizeProfile(array $raw): ?array
    {
        $year = (int) ($raw['year'] ?? 0);
        $month = (int) ($raw['month'] ?? 0);
        $day = (int) ($raw['day'] ?? 0);
        if ($year < 1800 || $year > 2100 || $month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        $city = trim((string) ($raw['city'] ?? ''));
        $hasCoords = isset($raw['lat'], $raw['lng'])
            && is_numeric($raw['lat'])
            && is_numeric($raw['lng']);
        if ($city === '' && !$hasCoords) {
            return null;
        }

        $hasHour = array_key_exists('hour', $raw) && $raw['hour'] !== '' && $raw['hour'] !== null;
        $hasMinute = array_key_exists('minute', $raw) && $raw['minute'] !== '' && $raw['minute'] !== null;
        $hour = $hasHour ? max(0, min(23, (int) $raw['hour'])) : 12;
        $minute = $hasMinute ? max(0, min(59, (int) $raw['minute'])) : 0;

        // Calculated charts always send hour/minute. Only an explicit "unknown"
        // flag may clear time_known — never drop it because tools return null.
        $explicitUnknown = $this->isExplicitlyUnknown($raw['time_known'] ?? null);
        $timeKnown = !$explicitUnknown && ($hasHour || $hasMinute
            || $this->parseTimeKnown($raw['time_known'] ?? null, false));
        if ($hasHour && $hasMinute && !$explicitUnknown) {
            $timeKnown = true;
        }
        if ($timeKnown && !$hasHour && !$hasMinute) {
            // Docs: hour/minute required when time_known=true.
            return null;
        }

        $profile = [
            'name' => trim((string) ($raw['name'] ?? '')) !== ''
                ? trim((string) $raw['name'])
                : 'Visitante',
            'year' => $year,
            'month' => $month,
            'day' => $day,
            'hour' => $hour,
            'minute' => $minute,
            'time_known' => $timeKnown,
            'house_system' => 'placidus',
            'zodiac_type' => 'tropical',
        ];

        if ($city !== '') {
            $profile['city'] = $city;
        }
        if ($hasCoords) {
            // Always forward coords (0,0 is invalid for BA etc. but still pass real floats).
            $profile['lat'] = (float) $raw['lat'];
            $profile['lng'] = (float) $raw['lng'];
        }
        $tz = trim((string) ($raw['tz_str'] ?? ''));
        if ($tz !== '') {
            $profile['tz_str'] = $tz;
        }

        return $profile;
    }

    private function isExplicitlyUnknown(mixed $raw): bool
    {
        if ($raw === null) {
            return false;
        }
        if (is_bool($raw)) {
            return $raw === false;
        }
        if (is_int($raw) || is_float($raw)) {
            return (int) $raw === 0;
        }
        if (is_string($raw)) {
            $v = strtolower(trim($raw));
            return in_array($v, ['0', 'false', 'no', 'off'], true);
        }

        return false;
    }

    private function parseTimeKnown(mixed $raw, bool $hasTimeFields): bool
    {
        if ($raw === null) {
            return $hasTimeFields;
        }
        if (is_bool($raw)) {
            return $raw;
        }
        if (is_int($raw) || is_float($raw)) {
            return (int) $raw !== 0;
        }
        if (is_string($raw)) {
            $v = strtolower(trim($raw));
            if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
            if (in_array($v, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
        }

        return $hasTimeFields;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function normalizeChart(array $raw): array
    {
        $type = strtolower(trim((string) ($raw['type'] ?? 'natal')));
        if (!in_array($type, ['natal', 'solar', 'transit', 'synastry', 'composite'], true)) {
            $type = 'natal';
        }

        $placements = [];
        foreach (($raw['placements'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $sign = trim((string) ($row['sign'] ?? ''));
            if ($name === '' || $sign === '') {
                continue;
            }
            $placements[] = [
                'id' => trim((string) ($row['id'] ?? '')),
                'name' => $name,
                'sign' => $sign,
                'degree' => trim((string) ($row['degree'] ?? '')),
                'retrograde' => (bool) ($row['retrograde'] ?? false),
            ];
            if (count($placements) >= 20) {
                break;
            }
        }

        // Prefer Ascendente first so element/angle answers see it before planets.
        usort($placements, static function (array $a, array $b): int {
            $rank = static function (array $row): int {
                $id = strtolower((string) ($row['id'] ?? ''));
                $name = strtolower((string) ($row['name'] ?? ''));
                if ($id === 'asc' || str_contains($name, 'ascend')) {
                    return 0;
                }
                return 1;
            };
            return $rank($a) <=> $rank($b);
        });

        $chart = [
            'type' => $type,
            'label' => trim((string) ($raw['label'] ?? '')),
            'placements' => $placements,
        ];

        if ($type === 'solar') {
            $chart['solar_year'] = (int) ($raw['solar_year'] ?? date('Y'));
            $chart['return_city'] = trim((string) ($raw['return_city'] ?? ''));
            if (isset($raw['return_lat'], $raw['return_lng'])) {
                $chart['return_lat'] = (float) $raw['return_lat'];
                $chart['return_lng'] = (float) $raw['return_lng'];
            }
        }

        if ($type === 'transit') {
            $chart['transit_date'] = trim((string) ($raw['transit_date'] ?? ''));
            $chart['current_city'] = trim((string) ($raw['current_city'] ?? ''));
            if (isset($raw['current_lat'], $raw['current_lng'])) {
                $chart['current_lat'] = (float) $raw['current_lat'];
                $chart['current_lng'] = (float) $raw['current_lng'];
            }
        }

        if (in_array($type, ['synastry', 'composite'], true)) {
            $chart['person_a'] = $this->normalizeCouplePerson(is_array($raw['person_a'] ?? null) ? $raw['person_a'] : []);
            $chart['person_b'] = $this->normalizeCouplePerson(is_array($raw['person_b'] ?? null) ? $raw['person_b'] : []);
        }

        if ($type === 'synastry') {
            $scores = [];
            foreach ((is_array($raw['scores'] ?? null) ? $raw['scores'] : []) as $key => $value) {
                if (!is_string($key) || !is_numeric($value)) {
                    continue;
                }
                $scores[$key] = (float) $value;
                if (count($scores) >= 10) {
                    break;
                }
            }
            $chart['scores'] = $scores;
            $arch = is_array($raw['archetype'] ?? null) ? $raw['archetype'] : null;
            $chart['archetype'] = $arch !== null ? [
                'id' => trim((string) ($arch['id'] ?? '')),
                'label' => trim((string) ($arch['label'] ?? '')),
                'one_liner' => trim((string) ($arch['one_liner'] ?? '')),
            ] : null;
            $aspects = [];
            foreach (($raw['aspects'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $title = trim((string) ($row['title'] ?? ''));
                $aPoint = trim((string) ($row['a_point'] ?? ''));
                $bPoint = trim((string) ($row['b_point'] ?? ''));
                if ($title === '' && ($aPoint === '' || $bPoint === '')) {
                    continue;
                }
                $aspects[] = [
                    'a_point' => $aPoint,
                    'b_point' => $bPoint,
                    'aspect' => trim((string) ($row['aspect'] ?? '')),
                    'orb' => trim((string) ($row['orb'] ?? '')),
                    'polarity' => trim((string) ($row['polarity'] ?? '')),
                    'title' => $title,
                    'note' => mb_substr(trim((string) ($row['note'] ?? '')), 0, 280),
                ];
                if (count($aspects) >= 12) {
                    break;
                }
            }
            $chart['aspects'] = $aspects;
        }

        return $chart;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{name: string, year: int, month: int, day: int, city: string}
     */
    private function normalizeCouplePerson(array $raw): array
    {
        return [
            'name' => trim((string) ($raw['name'] ?? '')),
            'year' => (int) ($raw['year'] ?? 0),
            'month' => (int) ($raw['month'] ?? 0),
            'day' => (int) ($raw['day'] ?? 0),
            'city' => trim((string) ($raw['city'] ?? '')),
        ];
    }

    /**
     * @param array<string, mixed> $chart
     */
    private function referenceDateForChart(array $chart, string $tz): string
    {
        $type = (string) ($chart['type'] ?? 'natal');
        if ($type === 'transit') {
            $when = (string) ($chart['transit_date'] ?? '');
            if ($when !== '') {
                try {
                    $dt = new \DateTimeImmutable($when, new \DateTimeZone($tz));
                    return $dt->format('Y-m-d');
                } catch (\Throwable) {
                    // fall through
                }
            }
        }
        if ($type === 'solar') {
            $year = (int) ($chart['solar_year'] ?? 0);
            if ($year >= 1900 && $year <= 2100) {
                return sprintf('%04d-01-01', $year);
            }
        }

        return (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');
    }

    /**
     * Client-managed history for memory=request (solar/transit/synastry/composite). Max 12 turns.
     *
     * @param list<mixed> $raw
     * @return list<array{role: string, content: string}>
     */
    private function normalizeHistory(array $raw): array
    {
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $role = strtolower(trim((string) ($row['role'] ?? '')));
            if (!in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            $content = trim((string) ($row['content'] ?? $row['text'] ?? ''));
            if ($content === '') {
                continue;
            }
            $out[] = [
                'role' => $role,
                'content' => mb_substr($content, 0, 1500),
            ];
            if (count($out) >= 12) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $chart
     */
    private function wrapMessageWithBirthContext(
        string $message,
        array $profile,
        array $chart = [],
    ): string {
        $name = (string) ($profile['name'] ?? 'Visitante');
        $date = sprintf(
            '%02d/%02d/%04d',
            (int) $profile['day'],
            (int) $profile['month'],
            (int) $profile['year'],
        );
        $time = sprintf('%02d:%02d', (int) $profile['hour'], (int) $profile['minute']);
        $city = (string) ($profile['city'] ?? '');
        $coords = isset($profile['lat'], $profile['lng'])
            ? sprintf('lat %s, lng %s', $profile['lat'], $profile['lng'])
            : '';
        $place = trim($city . ($coords !== '' ? ($city !== '' ? ' (' . $coords . ')' : $coords) : ''));
        $tz = (string) ($profile['tz_str'] ?? '');
        $timeKnown = !empty($profile['time_known']);
        // Replies are always Spanish regardless of UI locale / FreeAstroAPI defaults.
        $placementLines = $this->formatPlacementLines($chart, 'es');
        $questionLine = 'Pregunta: ' . $message;
        $timeLine = $timeKnown
            ? "Hora de nacimiento CONFIRMADA: {$time} (time_known=true). Usá esta hora exacta."
            : 'Hora: desconocida (hora conocida = no)';
        $timeRule = $timeKnown
            ? 'HORA CONOCIDA: está prohibido decir que la hora es desconocida, que falta la hora, o que no se pueden precisar casas/ascendente. Si una herramienta dice time_known null/unknown, IGNORALA — los datos de arriba mandan.'
            : null;
        $chartLines = $this->chartInstructionLinesEs($chart, $placementLines);
        $identity = array_values(array_filter([
            "Nombre: {$name}",
            "Fecha de nacimiento: {$date}",
            $timeLine,
            $place !== '' ? "Lugar: {$place}" : null,
            $tz !== '' ? "Zona horaria: {$tz}" : null,
            $timeRule,
        ], static fn ($line) => $line !== null && $line !== ''));
        // Language rule first, then chart-type + placements so natal tools cannot bury them.
        $block = implode("\n", array_merge(
            [
                'IDIOMA OBLIGATORIO: Respondé TODO el mensaje en español (rioplatense). Prohibido inglés u otros idiomas.',
                '[Contexto AUTORITATIVO de carta — anula cualquier dato natal de herramientas]',
            ],
            $chartLines,
            $identity,
            [
                'Respondé SIEMPRE en español. Si una herramienta o memoria trae texto en inglés, traducilo y contestá solo en español.',
                '',
                $questionLine,
            ],
        ));

        // Keep under FreeAstroAPI 4000-char message limit without chopping the question.
        if (mb_strlen($block) > 4000) {
            $overhead = mb_strlen($questionLine) + 2;
            $head = mb_substr($block, 0, max(0, 4000 - $overhead));
            $block = rtrim($head) . "\n\n" . $questionLine;
            if (mb_strlen($block) > 4000) {
                $block = mb_substr($block, 0, 4000);
            }
        }

        return $block;
    }

    /**
     * @param array<string, mixed> $chart
     * @return list<string>
     */
    private function formatPlacementLines(array $chart, string $locale): array
    {
        $lines = [];
        foreach (($chart['placements'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = (string) ($row['name'] ?? '');
            $sign = (string) ($row['sign'] ?? '');
            if ($name === '' || $sign === '') {
                continue;
            }
            $deg = trim((string) ($row['degree'] ?? ''));
            $rx = !empty($row['retrograde'])
                ? ($locale === 'en' ? ' Rx' : ' Rx')
                : '';
            $lines[] = $deg !== ''
                ? "{$name}: {$sign} {$deg}{$rx}"
                : "{$name}: {$sign}{$rx}";
        }
        return $lines;
    }

    /**
     * @param array<string, mixed> $chart
     * @param list<string> $placementLines
     * @return list<string>
     */
    private function chartInstructionLinesEs(array $chart, array $placementLines): array
    {
        $type = (string) ($chart['type'] ?? 'natal');
        if ($type === 'solar') {
            $year = (int) ($chart['solar_year'] ?? date('Y'));
            $city = trim((string) ($chart['return_city'] ?? ''));
            $lines = [
                "Tipo de carta en pantalla: REVOLUCIÓN SOLAR {$year}.",
                'REGLAS OBLIGATORIAS: interpretá SOLO esta revolución solar. Nunca digas «carta natal». Nunca uses posiciones natales.',
                'Si una herramienta interna devuelve planetas/signos distintos a la lista de abajo, IGNORALA — la lista es la única fuente válida (incluye Ascendente).',
                'Nombrá el tipo como «revolución solar» o «carta de retorno».',
            ];
            if ($city !== '') {
                $lines[] = "Ciudad de retorno: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Posiciones calculadas de la revolución solar (fuente única):';
                $lines = array_merge($lines, $placementLines);
            } else {
                $lines[] = 'ADVERTENCIA: no llegaron posiciones; pedí recalcular la revolución antes de inventar signos.';
            }
            return $lines;
        }

        if ($type === 'transit') {
            $when = trim((string) ($chart['transit_date'] ?? ''));
            $city = trim((string) ($chart['current_city'] ?? ''));
            $lines = [
                'Tipo de carta en pantalla: TRÁNSITOS (cielo del momento).',
                'REGLAS OBLIGATORIAS: interpretá SOLO con las posiciones de tránsitos listadas abajo. Nunca digas «carta natal» como si fuera esta vista.',
                'Si una herramienta interna muestra posiciones natales distintas, IGNORALA — la lista de abajo manda (incluye Ascendente si está).',
                'Nombrá el tipo como «tránsitos» o «cielo de este momento».',
            ];
            if ($when !== '') {
                $lines[] = "Momento del tránsito: {$when}";
            }
            if ($city !== '') {
                $lines[] = "Ciudad actual: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Posiciones calculadas de tránsitos (fuente única):';
                $lines = array_merge($lines, $placementLines);
            } else {
                $lines[] = 'ADVERTENCIA: no llegaron posiciones; pedí recalcular los tránsitos antes de inventar signos.';
            }
            return $lines;
        }

        if ($type === 'synastry') {
            $a = is_array($chart['person_a'] ?? null) ? $chart['person_a'] : [];
            $b = is_array($chart['person_b'] ?? null) ? $chart['person_b'] : [];
            $aName = trim((string) ($a['name'] ?? 'Persona A')) ?: 'Persona A';
            $bName = trim((string) ($b['name'] ?? 'Persona B')) ?: 'Persona B';
            $lines = [
                'Tipo de carta en pantalla: SINASTRÍA (diálogo entre dos cartas natales).',
                'REGLAS OBLIGATORIAS: interpretá SOLO la dinámica entre ambas personas con los aspectos y scores de abajo. Nunca reduzcas esto a una sola carta natal.',
                'Si una herramienta interna muestra solo un natal o posiciones distintas, IGNORALA — la sinastría listada manda.',
                'Nombrá el tipo como «sinastría» o «dinámica del vínculo».',
                "Persona A: {$aName}",
                "Persona B: {$bName}",
            ];
            $arch = is_array($chart['archetype'] ?? null) ? $chart['archetype'] : null;
            if ($arch !== null) {
                $label = trim((string) ($arch['label'] ?? ''));
                $one = trim((string) ($arch['one_liner'] ?? ''));
                if ($label !== '' || $one !== '') {
                    $lines[] = 'Arquetipo del vínculo: ' . trim($label . ($one !== '' ? ' — ' . $one : ''));
                }
            }
            $scores = is_array($chart['scores'] ?? null) ? $chart['scores'] : [];
            if ($scores !== []) {
                $bits = [];
                foreach ($scores as $key => $value) {
                    $bits[] = $key . '=' . (string) (int) round((float) $value);
                }
                $lines[] = 'Pulsos: ' . implode(', ', $bits);
            }
            $aspectLines = [];
            foreach (($chart['aspects'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $title = trim((string) ($row['title'] ?? ''));
                $orb = trim((string) ($row['orb'] ?? ''));
                $note = trim((string) ($row['note'] ?? ''));
                if ($title === '') {
                    $title = trim(
                        (string) ($row['a_point'] ?? '') . ' '
                        . (string) ($row['aspect'] ?? '') . ' '
                        . (string) ($row['b_point'] ?? '')
                    );
                }
                if ($title === '') {
                    continue;
                }
                $aspectLines[] = '- ' . $title
                    . ($orb !== '' ? " (orbe {$orb})" : '')
                    . ($note !== '' ? ': ' . $note : '');
            }
            if ($aspectLines !== []) {
                $lines[] = 'Aspectos clave entre ustedes (fuente única):';
                $lines = array_merge($lines, $aspectLines);
            } else {
                $lines[] = 'ADVERTENCIA: no llegaron aspectos; pedí recalcular la sinastría antes de inventar la dinámica.';
            }
            return $lines;
        }

        if ($type === 'composite') {
            $a = is_array($chart['person_a'] ?? null) ? $chart['person_a'] : [];
            $b = is_array($chart['person_b'] ?? null) ? $chart['person_b'] : [];
            $aName = trim((string) ($a['name'] ?? 'Persona A')) ?: 'Persona A';
            $bName = trim((string) ($b['name'] ?? 'Persona B')) ?: 'Persona B';
            $lines = [
                'Tipo de carta en pantalla: CARTA COMPUESTA (puntos medios del vínculo).',
                'REGLAS OBLIGATORIAS: interpretá SOLO la carta del lazo con las posiciones de puntos medios listadas abajo. No la trates como natal individual de una sola persona.',
                'Si una herramienta interna muestra un natal distinto, IGNORALA — la lista de puntos medios manda (incluye Ascendente si está).',
                'Nombrá el tipo como «carta compuesta» o «ADN del vínculo».',
                "Persona A: {$aName}",
                "Persona B: {$bName}",
            ];
            if ($placementLines !== []) {
                $lines[] = 'Posiciones de puntos medios (fuente única):';
                $lines = array_merge($lines, $placementLines);
            } else {
                $lines[] = 'ADVERTENCIA: no llegaron puntos medios; pedí recalcular la carta compuesta antes de inventar signos.';
            }
            return $lines;
        }

        $lines = [
            'Tipo de carta: CARTA NATAL.',
            'Interpretá con las posiciones natales listadas abajo.',
        ];
        if ($placementLines !== []) {
            $lines[] = 'Posiciones natales:';
            $lines = array_merge($lines, $placementLines);
        }
        return $lines;
    }

    /**
     * @param array<string, mixed> $chart
     * @param list<string> $placementLines
     * @return list<string>
     */
    private function chartInstructionLinesEn(array $chart, array $placementLines): array
    {
        $type = (string) ($chart['type'] ?? 'natal');
        if ($type === 'solar') {
            $year = (int) ($chart['solar_year'] ?? date('Y'));
            $city = trim((string) ($chart['return_city'] ?? ''));
            $lines = [
                "On-screen chart type: SOLAR RETURN {$year}.",
                'HARD RULES: interpret ONLY this solar return. Never say “natal chart”. Never use natal planet/sign placements.',
                'If an internal tool returns different planets/signs than the list below, IGNORE it — the list is the only valid source (includes Ascendant).',
                'Call the chart a “solar return” or “return chart”.',
            ];
            if ($city !== '') {
                $lines[] = "Return city: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Calculated solar-return positions (sole source):';
                $lines = array_merge($lines, $placementLines);
            } else {
                $lines[] = 'WARNING: no positions arrived; ask to recalculate the solar return before inventing signs.';
            }
            return $lines;
        }

        if ($type === 'transit') {
            $when = trim((string) ($chart['transit_date'] ?? ''));
            $city = trim((string) ($chart['current_city'] ?? ''));
            $lines = [
                'On-screen chart type: TRANSITS (sky of this moment).',
                'HARD RULES: interpret ONLY with the transit positions listed below. Never call this view a natal chart.',
                'If an internal tool shows conflicting natal positions, IGNORE it — the list below wins (includes Ascendant when present).',
                'Call the chart “transits” or “the sky of this moment”.',
            ];
            if ($when !== '') {
                $lines[] = "Transit moment: {$when}";
            }
            if ($city !== '') {
                $lines[] = "Current city: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Calculated transit positions (sole source):';
                $lines = array_merge($lines, $placementLines);
            } else {
                $lines[] = 'WARNING: no positions arrived; ask to recalculate transits before inventing signs.';
            }
            return $lines;
        }

        if ($type === 'synastry') {
            $a = is_array($chart['person_a'] ?? null) ? $chart['person_a'] : [];
            $b = is_array($chart['person_b'] ?? null) ? $chart['person_b'] : [];
            $aName = trim((string) ($a['name'] ?? 'Person A')) ?: 'Person A';
            $bName = trim((string) ($b['name'] ?? 'Person B')) ?: 'Person B';
            $lines = [
                'On-screen chart type: SYNASTRY (dialogue between two natal charts).',
                'HARD RULES: interpret ONLY the bond dynamic with the aspects and scores below. Never reduce this to a single natal chart.',
                'If an internal tool shows only one natal or different placements, IGNORE it — the synastry list wins.',
                'Call the chart “synastry” or “relationship dynamic”.',
                "Person A: {$aName}",
                "Person B: {$bName}",
            ];
            $arch = is_array($chart['archetype'] ?? null) ? $chart['archetype'] : null;
            if ($arch !== null) {
                $label = trim((string) ($arch['label'] ?? ''));
                $one = trim((string) ($arch['one_liner'] ?? ''));
                if ($label !== '' || $one !== '') {
                    $lines[] = 'Bond archetype: ' . trim($label . ($one !== '' ? ' — ' . $one : ''));
                }
            }
            $scores = is_array($chart['scores'] ?? null) ? $chart['scores'] : [];
            if ($scores !== []) {
                $bits = [];
                foreach ($scores as $key => $value) {
                    $bits[] = $key . '=' . (string) (int) round((float) $value);
                }
                $lines[] = 'Scores: ' . implode(', ', $bits);
            }
            $aspectLines = [];
            foreach (($chart['aspects'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $title = trim((string) ($row['title'] ?? ''));
                $orb = trim((string) ($row['orb'] ?? ''));
                $note = trim((string) ($row['note'] ?? ''));
                if ($title === '') {
                    $title = trim(
                        (string) ($row['a_point'] ?? '') . ' '
                        . (string) ($row['aspect'] ?? '') . ' '
                        . (string) ($row['b_point'] ?? '')
                    );
                }
                if ($title === '') {
                    continue;
                }
                $aspectLines[] = '- ' . $title
                    . ($orb !== '' ? " (orb {$orb})" : '')
                    . ($note !== '' ? ': ' . $note : '');
            }
            if ($aspectLines !== []) {
                $lines[] = 'Key aspects between you (sole source):';
                $lines = array_merge($lines, $aspectLines);
            } else {
                $lines[] = 'WARNING: no aspects arrived; ask to recalculate synastry before inventing the dynamic.';
            }
            return $lines;
        }

        if ($type === 'composite') {
            $a = is_array($chart['person_a'] ?? null) ? $chart['person_a'] : [];
            $b = is_array($chart['person_b'] ?? null) ? $chart['person_b'] : [];
            $aName = trim((string) ($a['name'] ?? 'Person A')) ?: 'Person A';
            $bName = trim((string) ($b['name'] ?? 'Person B')) ?: 'Person B';
            $lines = [
                'On-screen chart type: COMPOSITE CHART (relationship midpoints).',
                'HARD RULES: interpret ONLY the bond chart with the midpoint placements listed below. Do not treat it as one person’s natal chart.',
                'If an internal tool shows a conflicting natal, IGNORE it — the midpoint list wins (includes Ascendant when present).',
                'Call the chart a “composite chart” or “DNA of the bond”.',
                "Person A: {$aName}",
                "Person B: {$bName}",
            ];
            if ($placementLines !== []) {
                $lines[] = 'Calculated midpoint positions (sole source):';
                $lines = array_merge($lines, $placementLines);
            } else {
                $lines[] = 'WARNING: no midpoints arrived; ask to recalculate the composite before inventing signs.';
            }
            return $lines;
        }

        $lines = [
            'Chart type: NATAL CHART.',
            'Interpret with the natal positions listed below.',
        ];
        if ($placementLines !== []) {
            $lines[] = 'Natal positions:';
            $lines = array_merge($lines, $placementLines);
        }
        return $lines;
    }
}

