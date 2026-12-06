<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\ChatQuota;
use App\Support\I18n;

/**
 * Server-side proxy for FreeAstroAPI Hosted Western AI Chat.
 * Keeps FREE_ASTRO_API_KEY off the browser.
 */
final class ChatController extends Controller
{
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

        // Soft 3-query limit scoped by normalized birth-form name.
        $personName = (string) ($profile['name'] ?? '');
        $quota = ChatQuota::status($fingerprint, $personName);
        if ($quota['limited']) {
            $this->json(429, [
                'error' => true,
                'code' => 'chat_limit',
                'message' => $this->t('chat.limit'),
                'quota' => [
                    'used' => $quota['used'],
                    'remaining' => 0,
                    'limit' => ChatQuota::MAX_QUERIES,
                ],
            ]);
            return;
        }

        // Default UI locale is Spanish; only force English when the page is EN.
        $locale = I18n::normalize((string) ($body['locale'] ?? $this->lang()));
        $conversationId = isset($body['conversation_id']) ? trim((string) $body['conversation_id']) : '';
        $conversationId = mb_substr($conversationId, 0, 120);

        $tz = (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');
        $chart = $this->normalizeChart(is_array($body['chart'] ?? null) ? $body['chart'] : []);
        $referenceDate = $this->referenceDateForChart($chart, $tz);

        // FreeAstroAPI hosted chat defaults to natal tools from profile. For solar/transit
        // pages we inject the calculated placements + chart-type so answers match the UI.
        // Also prepends confirmed birth facts (time_known quirk) and pins language.
        $apiMessage = $this->wrapMessageWithBirthContext($message, $profile, $locale, $chart);

        $payload = [
            'message' => $apiMessage,
            'memory' => 'thread',
            'profile' => $profile,
            'locale' => $locale === 'en' ? 'en' : 'es',
            'tone' => 'clear',
            'reference_date' => $referenceDate,
            'debug' => false,
        ];
        if ($conversationId !== '') {
            $payload['conversation_id'] = $conversationId;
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
            'conversation_id' => is_string($result['conversation_id'] ?? null)
                ? (string) $result['conversation_id']
                : null,
            'needs_birth_data' => (bool) ($result['needs_birth_data'] ?? false),
            'quota' => [
                'used' => $after['used'],
                'remaining' => $after['remaining'],
                'limit' => ChatQuota::MAX_QUERIES,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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

        // Never drop a known birth time: if the form sent hour/minute and did not
        // explicitly mark time unknown, force time_known=true for the API.
        $timeKnown = $this->parseTimeKnown($raw['time_known'] ?? null, $hasHour || $hasMinute);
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
            $profile['lat'] = (float) $raw['lat'];
            $profile['lng'] = (float) $raw['lng'];
        }
        $tz = trim((string) ($raw['tz_str'] ?? ''));
        if ($tz !== '') {
            $profile['tz_str'] = $tz;
        }

        return $profile;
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
        if (!in_array($type, ['natal', 'solar', 'transit'], true)) {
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
            if (count($placements) >= 16) {
                break;
            }
        }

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

        return $chart;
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
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $chart
     */
    private function wrapMessageWithBirthContext(
        string $message,
        array $profile,
        string $locale,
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
        $chartType = (string) ($chart['type'] ?? 'natal');
        $placementLines = $this->formatPlacementLines($chart, $locale);

        if ($locale === 'en') {
            $timeLine = $timeKnown
                ? "Birth time: {$time} (time known = yes — use this exact time; do not say time is unknown)"
                : 'Birth time: unknown (time_known = false)';
            $chartLines = $this->chartInstructionLinesEn($chart, $placementLines);
            $block = implode("\n", array_filter([
                '[Confirmed chart context — do not ignore]',
                "Name: {$name}",
                "Birth date: {$date}",
                $timeLine,
                $place !== '' ? "Place: {$place}" : null,
                $tz !== '' ? "Timezone: {$tz}" : null,
                ...$chartLines,
                'Always answer in English.',
                '',
                'User question: ' . $message,
            ], static fn ($line) => $line !== null && $line !== ''));
        } else {
            $timeLine = $timeKnown
                ? "Hora: {$time} (hora conocida = sí — usá esta hora exacta; no digas que la hora es desconocida)"
                : 'Hora: desconocida (hora conocida = no)';
            $chartLines = $this->chartInstructionLinesEs($chart, $placementLines);
            $block = implode("\n", array_filter([
                '[Contexto de carta — datos confirmados de la consulta]',
                "Nombre: {$name}",
                "Fecha de nacimiento: {$date}",
                $timeLine,
                $place !== '' ? "Lugar: {$place}" : null,
                $tz !== '' ? "Zona horaria: {$tz}" : null,
                ...$chartLines,
                'Respondé SIEMPRE en español.',
                '',
                'Pregunta: ' . $message,
            ], static fn ($line) => $line !== null && $line !== ''));
        }

        // Keep under FreeAstroAPI 4000-char message limit.
        if (mb_strlen($block) > 4000) {
            return mb_substr($block, 0, 4000);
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
                "Tipo de carta: REVOLUCIÓN SOLAR {$year} (NO uses la carta natal para planetas/signos).",
                'Interpretá SOLO con las posiciones de la revolución solar listadas abajo.',
            ];
            if ($city !== '') {
                $lines[] = "Ciudad de retorno: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Posiciones de la revolución solar:';
                $lines = array_merge($lines, $placementLines);
            }
            return $lines;
        }

        if ($type === 'transit') {
            $when = trim((string) ($chart['transit_date'] ?? ''));
            $city = trim((string) ($chart['current_city'] ?? ''));
            $lines = [
                'Tipo de carta: TRÁNSITOS (cielo del momento sobre el natal — no confundas con posiciones natales solas).',
                'Interpretá con las posiciones de tránsitos listadas abajo.',
            ];
            if ($when !== '') {
                $lines[] = "Momento del tránsito: {$when}";
            }
            if ($city !== '') {
                $lines[] = "Ciudad actual: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Posiciones de tránsitos:';
                $lines = array_merge($lines, $placementLines);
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
                "Chart type: SOLAR RETURN {$year} (do NOT use natal planet/sign placements).",
                'Interpret ONLY with the solar-return positions listed below.',
            ];
            if ($city !== '') {
                $lines[] = "Return city: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Solar return positions:';
                $lines = array_merge($lines, $placementLines);
            }
            return $lines;
        }

        if ($type === 'transit') {
            $when = trim((string) ($chart['transit_date'] ?? ''));
            $city = trim((string) ($chart['current_city'] ?? ''));
            $lines = [
                'Chart type: TRANSITS (sky of the moment over the natal — do not confuse with natal-only positions).',
                'Interpret with the transit positions listed below.',
            ];
            if ($when !== '') {
                $lines[] = "Transit moment: {$when}";
            }
            if ($city !== '') {
                $lines[] = "Current city: {$city}";
            }
            if ($placementLines !== []) {
                $lines[] = 'Transit positions:';
                $lines = array_merge($lines, $placementLines);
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

