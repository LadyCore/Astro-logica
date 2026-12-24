<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DailySky;
use App\Models\LunarPhase;
use App\Models\NatalChart;
use App\Models\PlanetPosition;
use RuntimeException;

/**
 * FreeAstroAPI client (ephemeris + natal).
 *
 * Lives in app/Services (project convention; not src/Services).
 * Controllers pass the app config array: new AstroService($this->config).
 * Also accepts a bare API key string: new AstroService($apiKey).
 */
final class AstroService
{
    private string $apiKey;

    private string $baseUrl;

    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param array<string, mixed>|string $configOrApiKey App config or raw API key
     */
    public function __construct(array|string $configOrApiKey)
    {
        if (is_string($configOrApiKey)) {
            $this->apiKey = $configOrApiKey;
            $this->baseUrl = 'https://api.freeastroapi.com';
            $this->config = [
                'timezone' => date_default_timezone_get() ?: 'UTC',
                'debug' => false,
                'astro_api' => [
                    'base_url' => $this->baseUrl,
                    'api_key' => $this->apiKey,
                    'timeout' => 15,
                    'ephemeris_path' => '/api/v1/ephemeris/calculate',
                    'natal_path' => '/api/v1/natal/calculate',
                    'bodies' => [
                        'Sun', 'Moon', 'Mercury', 'Venus', 'Mars',
                        'Jupiter', 'Saturn', 'Uranus', 'Neptune', 'Pluto',
                    ],
                ],
            ];
            return;
        }

        $this->config = $configOrApiKey;
        $api = $configOrApiKey['astro_api'] ?? [];
        $this->apiKey = is_string($api['api_key'] ?? null) ? (string) $api['api_key'] : '';
        $this->baseUrl = rtrim((string) ($api['base_url'] ?? 'https://api.freeastroapi.com'), '/');
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Daily sky for controllers/views (typed model + mock fallback).
     * Pass a Y-m-d string or DateTimeImmutable; null = now in app timezone.
     */
    public function getDailySky(\DateTimeImmutable|string|null $date = null): DailySky
    {
        $tz = new \DateTimeZone((string) ($this->config['timezone'] ?? 'UTC'));
        if ($date instanceof \DateTimeImmutable) {
            $moment = $date;
        } elseif (is_string($date) && $date !== '') {
            $moment = new \DateTimeImmutable($date . ' 12:00:00', $tz);
        } else {
            $moment = new \DateTimeImmutable('now', $tz);
        }

        if (!$this->hasApiKey()) {
            return $this->mockDailySky($moment);
        }

        // Bucket "now" to reduce FreeAstroAPI 429s across Inicio/Hoy refreshes.
        $cacheMoment = $this->skyCacheMoment($moment);
        $cached = $this->readSkyCache($cacheMoment);
        if ($cached !== null) {
            return $cached;
        }

        try {
            $sky = $this->fetchDailySkyFromApi($moment);
            $this->writeSkyCache($cacheMoment, $sky);
            return $sky;
        } catch (\Throwable $e) {
            if (!empty($this->config['debug'])) {
                error_log('[AstroService] ephemeris failed, using mock: ' . $e->getMessage());
            }
            // Prefer last live snapshot over inventing a demo sky when rate-limited.
            $stale = $this->readSkyCache($cacheMoment, allowExpired: true);
            if ($stale !== null && $stale->source === 'api') {
                return new DailySky(
                    moment: $stale->moment,
                    bodies: $stale->bodies,
                    lunarPhase: $stale->lunarPhase,
                    source: 'api',
                    meta: array_merge($stale->meta, [
                        'cache' => 'stale',
                        'error' => $e->getMessage(),
                        'note' => 'Serving cached live sky after API error.',
                    ]),
                );
            }
            $sky = $this->mockDailySky($moment);
            return new DailySky(
                moment: $sky->moment,
                bodies: $sky->bodies,
                lunarPhase: $sky->lunarPhase,
                source: 'mock-fallback',
                meta: array_merge($sky->meta, [
                    'error' => $e->getMessage(),
                    'note' => 'API call failed; showing mock sky.',
                ]),
            );
        }
    }

    /**
     * Raw ephemeris snapshot (FreeAstroAPI JSON) or error array.
     *
     * @return array<string, mixed>
     */
    public function getDailySkyRaw(?string $date = null): array
    {
        $tz = new \DateTimeZone((string) ($this->config['timezone'] ?? 'UTC'));
        if ($date !== null && $date !== '') {
            $moment = new \DateTimeImmutable($date . ' 12:00:00', $tz);
        } else {
            $moment = new \DateTimeImmutable('now', $tz);
        }

        $api = $this->config['astro_api'] ?? [];
        $path = (string) ($api['ephemeris_path'] ?? '/api/v1/ephemeris/calculate');
        $bodiesList = $api['bodies'] ?? [
            'Sun', 'Moon', 'Mercury', 'Venus', 'Mars',
            'Jupiter', 'Saturn', 'Uranus', 'Neptune', 'Pluto',
        ];

        return $this->request($path, $this->ephemerisPayload($moment, $bodiesList));
    }

    /**
     * Natal chart calculation.
     *
     * Accepts either:
     * - Simple: date, time, latitude, longitude [, house_system]
     * - Rich: year, month, day, city, hour, minute, lat, lng, …
     *
     * @param array<string, mixed> $birthData
     */
    public function getNatalChart(array $birthData): NatalChart
    {
        if (!$this->hasApiKey()) {
            throw new RuntimeException(
                'Todavía no está configurada la conexión al cielo en vivo.'
            );
        }

        $payload = $this->normalizeNatalPayload($birthData);
        $path = (string) ($this->config['astro_api']['natal_path'] ?? '/api/v1/natal/calculate');
        $raw = $this->request($path, $payload);

        if (!empty($raw['error'])) {
            $msg = is_string($raw['message'] ?? null) ? $raw['message'] : 'Natal API error';
            throw new RuntimeException($msg . (isset($raw['http_code']) ? ' (HTTP ' . $raw['http_code'] . ')' : ''));
        }

        return new NatalChart(payload: $raw, source: 'api');
    }

    /**
     * Raw natal call — same payload rules as getNatalChart, returns array.
     *
     * @param array<string, mixed> $birthData
     * @return array<string, mixed>
     */
    public function getNatalChartRaw(array $birthData): array
    {
        $path = (string) ($this->config['astro_api']['natal_path'] ?? '/api/v1/natal/calculate');
        return $this->request($path, $this->normalizeNatalPayload($birthData));
    }

    /**
     * SVG wheel for the current sky (uses natal/chart with "now" as the moment).
     * Default visual: FreeAstroAPI editorial preset "Ivory Ink" (light paper + ink).
     * Returns null when there is no API key or the request fails (caller keeps fallback art).
     *
     * @param string $themePreset ivory-ink|dark (ivory-ink is the Hoy default)
     */
    public function getDailySkyChartSvg(?\DateTimeImmutable $moment = null, string $themePreset = 'ivory-ink'): ?string
    {
        if (!$this->hasApiKey()) {
            return null;
        }

        $tz = new \DateTimeZone((string) ($this->config['timezone'] ?? 'UTC'));
        $moment ??= new \DateTimeImmutable('now', $tz);
        $preset = strtolower($themePreset);
        if ($preset === 'light' || $preset === 'ivory' || $preset === 'ivory_ink') {
            $preset = 'ivory-ink';
        }
        if ($preset !== 'dark' && $preset !== 'ivory-ink') {
            $preset = 'ivory-ink';
        }

        $cacheSeconds = (int) ($this->config['astro_api']['chart_cache_seconds'] ?? 900);
        $bucket = (int) floor(((int) $moment->format('i')) / 15) * 15;
        $cacheKey = sprintf(
            'sky-chart-%s-%s-%02d.svg',
            $preset,
            $moment->format('YmdH'),
            $bucket
        );
        $cached = $this->readChartCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $api = $this->config['astro_api'] ?? [];
        $path = (string) ($api['chart_svg_path'] ?? '/api/v1/natal/chart/');
        $themeType = $preset === 'dark' ? 'dark' : 'light';
        $chartConfig = $preset === 'dark'
            ? [
                'chart_background' => '#010c1d',
                'aspect_circle_background' => '#06101c',
                'custom_planet_color' => '#e4c48a',
                'custom_sign_color' => '#c9a46a',
                'custom_house_color' => '#9aa8bb',
                'custom_sign_bg_color' => '#0a1422',
                'custom_house_bg_color' => '#06101c',
                'planet_color_mode' => 'sign',
                'show_retrograde_markers' => true,
                'retrograde_marker_style' => 'rx',
                'show_aspect_symbols' => false,
                'planet_symbol_scale' => 0.38,
                'sign_symbol_scale' => 0.55,
            ]
            // FreeAstroAPI editorial preset: Ivory Ink
            : [
                'chart_background' => '#F6F1E8',
                'aspect_circle_background' => '#FAF6EE',
                'custom_planet_color' => '#1E1B18',
                'custom_sign_color' => '#6A5B48',
                'custom_house_color' => '#3E362C',
                'custom_sign_bg_color' => '#EFE4D3',
                'custom_house_bg_color' => '#FAF6EE',
                'sign_line_color' => '#3A3128',
                'house_line_color' => '#8C7C68',
                'aspect_conjunction_color' => '#2F2A24',
                'aspect_opposition_color' => '#A1362A',
                'aspect_trine_color' => '#1F4E79',
                'aspect_square_color' => '#8F2B23',
                'aspect_sextile_color' => '#355E8D',
                'aspect_quincunx_color' => '#4D6A3A',
                'show_retrograde_markers' => true,
                'retrograde_marker_style' => 'rx',
                'show_aspect_symbols' => false,
                'planet_symbol_scale' => 0.38,
                'sign_symbol_scale' => 0.55,
            ];

        $payload = [
            'name' => 'Cielo del día',
            'year' => (int) $moment->format('Y'),
            'month' => (int) $moment->format('n'),
            'day' => (int) $moment->format('j'),
            'hour' => (int) $moment->format('G'),
            'minute' => (int) $moment->format('i'),
            'time_known' => true,
            'city' => (string) ($api['sky_city'] ?? 'Buenos Aires'),
            'lat' => (float) ($api['sky_lat'] ?? -34.6037),
            'lng' => (float) ($api['sky_lng'] ?? -58.3816),
            'tz_str' => (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires'),
            'house_system' => 'placidus',
            'zodiac_type' => 'tropical',
            'format' => 'svg',
            'size' => 720,
            'theme_type' => $themeType,
            'show_metadata' => false,
            'display_settings' => [
                'sun' => true,
                'moon' => true,
                'mercury' => true,
                'venus' => true,
                'mars' => true,
                'jupiter' => true,
                'saturn' => true,
                'uranus' => true,
                'neptune' => true,
                'pluto' => true,
                'chiron' => false,
                'north_node' => true,
                'lilith' => false,
            ],
            'chart_config' => $chartConfig,
        ];

        try {
            $svg = $this->requestSvg($path, $payload);
        } catch (\Throwable $e) {
            if (!empty($this->config['debug'])) {
                error_log('[AstroService] sky chart SVG failed: ' . $e->getMessage());
            }
            return null;
        }

        if ($svg === null || $svg === '') {
            return null;
        }

        $this->writeChartCache($cacheKey, $svg, $cacheSeconds);
        return $svg;
    }

    /**
     * Birth Chart SVG (FreeAstroAPI natal/chart) — Ivory Ink by default.
     *
     * @param array<string, mixed> $birthData
     */
    public function getBirthChartSvg(array $birthData, string $themePreset = 'ivory-ink'): ?string
    {
        if (!$this->hasApiKey()) {
            return null;
        }

        $natal = $this->normalizeNatalPayload($birthData);
        $preset = $this->normalizeThemePreset($themePreset);
        $cacheKey = 'birth-' . md5(json_encode([$natal, $preset], JSON_THROW_ON_ERROR)) . '.svg';
        $cached = $this->readChartCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $path = (string) ($this->config['astro_api']['chart_svg_path'] ?? '/api/v1/natal/chart/');
        $payload = array_merge($natal, $this->svgRenderOptions($preset), [
            'show_metadata' => false,
            'display_settings' => $this->defaultDisplaySettings(),
            'chart_config' => $this->chartConfigForPreset($preset),
        ]);

        return $this->fetchChartSvg($path, $payload, $cacheKey, 'birth chart SVG');
    }

    /**
     * Solar Return chart SVG — FreeAstroAPI /api/v1/natal/chart/solar-return
     *
     * @param array<string, mixed> $birthData
     */
    public function getSolarReturnChartSvg(array $birthData, int $year, string $themePreset = 'ivory-ink'): ?string
    {
        if (!$this->hasApiKey()) {
            return null;
        }

        $natal = $this->normalizeNatalPayload($birthData);
        $preset = $this->normalizeThemePreset($themePreset);
        $api = $this->config['astro_api'] ?? [];
        $returnCity = (string) ($birthData['return_city'] ?? $natal['city'] ?? $api['sky_city'] ?? 'Buenos Aires');
        $cacheKey = 'solar-' . md5(json_encode([$natal, $year, $returnCity, $preset], JSON_THROW_ON_ERROR)) . '.svg';
        $cached = $this->readChartCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $path = (string) ($api['solar_return_svg_path'] ?? '/api/v1/natal/chart/solar-return');
        $render = $this->svgRenderOptions($preset);
        $payload = [
            'natal' => array_merge($natal, $render, [
                'show_metadata' => false,
                'display_settings' => $this->defaultDisplaySettings(),
                'chart_config' => $this->chartConfigForPreset($preset),
            ]),
            'solar_return_year' => $year,
            'chart_mode' => 'solar_return_only',
            'solar_return_city' => $returnCity,
            'solar_return_tz_str' => (string) ($natal['tz_str'] ?? $this->config['timezone'] ?? 'AUTO'),
            'show_solar_return_aspects' => true,
        ];
        if (isset($birthData['return_lat'], $birthData['return_lng'])) {
            $payload['solar_return_lat'] = (float) $birthData['return_lat'];
            $payload['solar_return_lng'] = (float) $birthData['return_lng'];
        } elseif (isset($natal['lat'], $natal['lng'])) {
            $payload['solar_return_lat'] = (float) $natal['lat'];
            $payload['solar_return_lng'] = (float) $natal['lng'];
        }

        return $this->fetchChartSvg($path, $payload, $cacheKey, 'solar return SVG');
    }

    /**
     * Transit Chart SVG — FreeAstroAPI /api/v1/natal/chart/transits
     *
     * @param array<string, mixed> $birthData
     */
    public function getTransitChartSvg(
        array $birthData,
        ?string $transitDate = null,
        string $themePreset = 'ivory-ink',
    ): ?string {
        if (!$this->hasApiKey()) {
            return null;
        }

        $natal = $this->normalizeNatalPayload($birthData);
        $preset = $this->normalizeThemePreset($themePreset);
        $api = $this->config['astro_api'] ?? [];
        $tz = (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');
        $when = $transitDate && $transitDate !== ''
            ? $transitDate
            : (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d\TH:i');
        $currentCity = (string) ($birthData['current_city'] ?? $api['sky_city'] ?? 'Buenos Aires');
        $cacheKey = 'transit-' . md5(json_encode([$natal, $when, $currentCity, $preset], JSON_THROW_ON_ERROR)) . '.svg';
        $cached = $this->readChartCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $path = (string) ($api['transit_svg_path'] ?? '/api/v1/natal/chart/transits');
        $render = $this->svgRenderOptions($preset);
        $payload = [
            'natal' => array_merge($natal, $render, [
                'show_metadata' => false,
                'display_settings' => $this->defaultDisplaySettings(),
                'chart_config' => $this->chartConfigForPreset($preset),
            ]),
            'current_city' => $currentCity,
            'transit_date' => $when,
            'tz_str' => $tz,
            'show_inter_aspects' => true,
            'show_natal_aspects' => false,
            'show_transit_aspects' => false,
        ];
        if (isset($birthData['current_lat'], $birthData['current_lng'])) {
            $payload['current_lat'] = (float) $birthData['current_lat'];
            $payload['current_lng'] = (float) $birthData['current_lng'];
        } elseif (isset($api['sky_lat'], $api['sky_lng'])) {
            $payload['current_lat'] = (float) $api['sky_lat'];
            $payload['current_lng'] = (float) $api['sky_lng'];
        }

        return $this->fetchChartSvg($path, $payload, $cacheKey, 'transit chart SVG');
    }

    /**
     * Synastry bi-wheel SVG — FreeAstroAPI /api/v1/natal/chart/synastry
     *
     * @param array<string, mixed> $personA
     * @param array<string, mixed> $personB
     */
    public function getSynastryChartSvg(
        array $personA,
        array $personB,
        string $themePreset = 'ivory-ink',
    ): ?string {
        if (!$this->hasApiKey()) {
            return null;
        }

        $a = $this->normalizeNatalPayload($personA);
        $b = $this->normalizeNatalPayload($personB);
        $preset = $this->normalizeThemePreset($themePreset);
        $api = $this->config['astro_api'] ?? [];
        $cacheKey = 'synastry-' . md5(json_encode([$a, $b, $preset], JSON_THROW_ON_ERROR)) . '.svg';
        $cached = $this->readChartCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $path = (string) ($api['synastry_svg_path'] ?? '/api/v1/natal/chart/synastry');
        $render = $this->svgRenderOptions($preset);
        $display = $this->defaultDisplaySettings();
        $chartConfig = $this->chartConfigForPreset($preset);
        $payload = [
            'person_a' => array_merge($a, $render, [
                'show_metadata' => false,
                'display_settings' => $display,
                'chart_config' => $chartConfig,
            ]),
            'person_b' => array_merge($b, [
                'display_settings' => $display,
            ]),
            'show_inter_aspects' => true,
            'show_a_aspects' => false,
            'show_b_aspects' => false,
            'show_person_b_houses' => (bool) ($b['time_known'] ?? true),
            'show_person_b_angles' => (bool) ($b['time_known'] ?? true),
        ];

        return $this->fetchChartSvg($path, $payload, $cacheKey, 'synastry chart SVG');
    }

    /**
     * Composite midpoint wheel SVG — FreeAstroAPI /api/v1/natal/chart/composite
     *
     * @param array<string, mixed> $personA
     * @param array<string, mixed> $personB
     */
    public function getCompositeChartSvg(
        array $personA,
        array $personB,
        string $themePreset = 'ivory-ink',
    ): ?string {
        if (!$this->hasApiKey()) {
            return null;
        }

        $a = $this->normalizeNatalPayload($personA);
        $b = $this->normalizeNatalPayload($personB);
        $preset = $this->normalizeThemePreset($themePreset);
        $api = $this->config['astro_api'] ?? [];
        $cacheKey = 'composite-' . md5(json_encode([$a, $b, $preset], JSON_THROW_ON_ERROR)) . '.svg';
        $cached = $this->readChartCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $path = (string) ($api['composite_svg_path'] ?? '/api/v1/natal/chart/composite');
        $render = $this->svgRenderOptions($preset);
        $display = $this->defaultDisplaySettings();
        $chartConfig = $this->chartConfigForPreset($preset);
        $payload = [
            'person_a' => array_merge($a, $render, [
                'show_metadata' => false,
                'display_settings' => $display,
                'chart_config' => $chartConfig,
            ]),
            'person_b' => array_merge($b, [
                'display_settings' => $display,
            ]),
            'show_aspects' => true,
        ];

        return $this->fetchChartSvg($path, $payload, $cacheKey, 'composite chart SVG');
    }

    /**
     * Western synastry JSON — FreeAstroAPI /api/v2/western/synastry
     *
     * @param array<string, mixed> $personA
     * @param array<string, mixed> $personB
     * @return array<string, mixed>
     */
    public function getSynastryData(array $personA, array $personB): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta configurar la clave del cielo en vivo.'];
        }

        $a = $this->normalizeNatalPayload($personA);
        $b = $this->normalizeNatalPayload($personB);
        $api = $this->config['astro_api'] ?? [];
        $path = (string) ($api['synastry_path'] ?? '/api/v2/western/synastry');
        // Skip heavy overlay branch for the public brief UI (saves payload + latency).
        if (!str_contains($path, '?')) {
            $path .= '?overlays=false';
        }

        $payload = [
            'person_a' => $a,
            'person_b' => $b,
            'settings' => [
                'zodiac' => 'tropical',
                'house_system' => 'placidus',
                'aspect_set' => 'major',
                'bodies' => [
                    'sun', 'moon', 'mercury', 'venus', 'mars',
                    'jupiter', 'saturn', 'uranus', 'neptune', 'pluto', 'asc',
                ],
                'include' => [
                    'natal_snapshots' => true,
                    'aspects' => true,
                    'house_overlays' => false,
                    'scores' => true,
                    'archetype' => true,
                    'text' => false,
                ],
            ],
        ];

        return $this->request($path, $payload);
    }

    /**
     * Composite midpoint positions from two natal calculates (no public composite JSON endpoint).
     *
     * @param array<string, mixed> $personA
     * @param array<string, mixed> $personB
     * @return array{
     *   error?: bool,
     *   message?: string,
     *   person_a?: array<string, mixed>,
     *   person_b?: array<string, mixed>,
     *   source?: string
     * }
     */
    public function getCompositeNatalPair(array $personA, array $personB): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta configurar la clave del cielo en vivo.'];
        }

        $natalA = $this->getNatalChartRaw($personA);
        if (!empty($natalA['error'])) {
            return [
                'error' => true,
                'message' => is_string($natalA['message'] ?? null)
                    ? (string) $natalA['message']
                    : 'No se pudo calcular la carta de la persona A.',
            ];
        }

        // Soft rate-limit between two natal calculates.
        usleep(1_100_000);

        $natalB = $this->getNatalChartRaw($personB);
        if (!empty($natalB['error'])) {
            return [
                'error' => true,
                'message' => is_string($natalB['message'] ?? null)
                    ? (string) $natalB['message']
                    : 'No se pudo calcular la carta de la persona B.',
            ];
        }

        return [
            'person_a' => $natalA,
            'person_b' => $natalB,
            'source' => 'natal_midpoints',
        ];
    }

    /**
     * Solar Return JSON (planets/houses) — /api/v1/western/solar/calculate
     *
     * @param array<string, mixed> $birthData
     * @return array<string, mixed>
     */
    public function getSolarReturnData(array $birthData, int $year): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta configurar la clave del cielo en vivo.'];
        }

        $natal = $this->normalizeNatalPayload($birthData);
        $api = $this->config['astro_api'] ?? [];
        $tz = (string) ($natal['tz_str'] ?? $this->config['timezone'] ?? 'AUTO');
        $city = (string) ($birthData['return_city'] ?? $natal['city'] ?? $api['sky_city'] ?? 'Buenos Aires');
        $lat = (float) ($birthData['return_lat'] ?? $natal['lat'] ?? $api['sky_lat'] ?? -34.6037);
        $lng = (float) ($birthData['return_lng'] ?? $natal['lng'] ?? $api['sky_lng'] ?? -58.3816);

        $path = (string) ($api['solar_return_path'] ?? '/api/v1/western/solar/calculate');
        $payload = [
            'natal' => [
                'name' => (string) ($natal['name'] ?? 'Subject'),
                'year' => (int) $natal['year'],
                'month' => (int) $natal['month'],
                'day' => (int) $natal['day'],
                'hour' => (int) ($natal['hour'] ?? 12),
                'minute' => (int) ($natal['minute'] ?? 0),
                'time_known' => (bool) ($natal['time_known'] ?? true),
                'location' => [
                    'city' => (string) ($natal['city'] ?? $city),
                    'lat' => (float) ($natal['lat'] ?? $lat),
                    'lng' => (float) ($natal['lng'] ?? $lng),
                    'timezone' => $tz,
                ],
            ],
            'solar_return' => [
                'year' => $year,
                'location' => [
                    'city' => $city,
                    'lat' => $lat,
                    'lng' => $lng,
                    'timezone' => $tz,
                ],
            ],
        ];

        return $this->request($path, $payload);
    }

    /**
     * Transit-to-natal JSON — /api/v1/transits/calculate
     *
     * @param array<string, mixed> $birthData
     * @return array<string, mixed>
     */
    public function getTransitsData(array $birthData, ?string $transitDate = null): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta configurar la clave del cielo en vivo.'];
        }

        $natal = $this->normalizeNatalPayload($birthData);
        $api = $this->config['astro_api'] ?? [];
        $tz = (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');
        $when = $transitDate && $transitDate !== ''
            ? $transitDate
            : (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d\TH:i');

        $path = (string) ($api['transits_path'] ?? '/api/v1/transits/calculate');
        $payload = [
            'natal' => [
                'name' => (string) ($natal['name'] ?? 'Subject'),
                'year' => (int) $natal['year'],
                'month' => (int) $natal['month'],
                'day' => (int) $natal['day'],
                'hour' => (int) ($natal['hour'] ?? 12),
                'minute' => (int) ($natal['minute'] ?? 0),
                'time_known' => (bool) ($natal['time_known'] ?? true),
                'city' => (string) ($natal['city'] ?? ''),
                'lat' => (float) ($natal['lat'] ?? $api['sky_lat'] ?? -34.6037),
                'lng' => (float) ($natal['lng'] ?? $api['sky_lng'] ?? -58.3816),
                'tz_str' => (string) ($natal['tz_str'] ?? $tz),
            ],
            'current_city' => (string) ($birthData['current_city'] ?? $api['sky_city'] ?? 'Buenos Aires'),
            'current_lat' => (float) ($birthData['current_lat'] ?? $api['sky_lat'] ?? -34.6037),
            'current_lng' => (float) ($birthData['current_lng'] ?? $api['sky_lng'] ?? -58.3816),
            'transit_date' => $when,
            'tz_str' => $tz,
            'interpretation' => ['enable' => false],
        ];

        return $this->request($path, $payload);
    }

    /**
     * Chinese lunisolar calendar for a Gregorian date —
     * FreeAstroAPI GET /api/v1/chinese/calendar/{YYYY-MM-DD}
     *
     * Cached by date (default 24h). Prefer year_profiles.lunar_new_year for
     * the popular animal-year convention.
     *
     * @return array<string, mixed>
     */
    public function getChineseCalendar(string $date): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta FREE_ASTRO_API_KEY'];
        }

        $date = trim($date);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['error' => true, 'message' => 'Fecha inválida. Usá el formato AAAA-MM-DD.'];
        }

        $cached = $this->readChineseCalendarCache($date);
        if ($cached !== null) {
            $cached['_cache'] = 'hit';
            return $cached;
        }

        $api = $this->config['astro_api'] ?? [];
        $basePath = (string) ($api['chinese_calendar_path'] ?? '/api/v1/chinese/calendar');
        $path = rtrim($basePath, '/') . '/' . rawurlencode($date);

        $result = $this->curlGet($path, [], 'application/json');
        if ($result['http_code'] !== 200 || $result['body'] === '') {
            $detail = '';
            if ($result['body'] !== '') {
                $decoded = json_decode($result['body'], true);
                if (is_array($decoded)) {
                    $detail = is_string($decoded['detail'] ?? null)
                        ? (string) $decoded['detail']
                        : (is_string($decoded['message'] ?? null) ? (string) $decoded['message'] : '');
                }
            }
            if ($result['http_code'] === 429) {
                $stale = $this->readChineseCalendarCache($date, allowExpired: true);
                if ($stale !== null) {
                    $stale['_cache'] = 'stale';
                    return $stale;
                }
                return [
                    'error' => true,
                    'message' => 'El cielo en vivo está ocupado. Esperá un momento y reintentá.',
                    'http_code' => $result['http_code'],
                ];
            }
            $stale = $this->readChineseCalendarCache($date, allowExpired: true);
            if ($stale !== null) {
                $stale['_cache'] = 'stale';
                return $stale;
            }
            $base = $detail !== ''
                ? $detail
                : ($result['error'] !== '' ? $result['error'] : 'Error al consultar el calendario chino');
            return [
                'error' => true,
                'message' => $base,
                'http_code' => $result['http_code'],
            ];
        }

        $data = json_decode($result['body'], true);
        if (!is_array($data)) {
            return ['error' => true, 'message' => 'Respuesta inválida'];
        }

        $this->writeChineseCalendarCache($date, $data);
        $data['_cache'] = 'miss';
        return $data;
    }

    /**
     * Tropical Sun ingresses for the home season block.
     *
     * Starts from the verified table in config/solar_ingress.php so Hostinger
     * keeps working without a live call. When a key is present, sky-events
     * refreshes the current and next ingress and can fill years outside the
     * table. Results are cached under storage/cache/. If a moment is not
     * bracketed by verified ingresses, the list is returned as-is and the
     * home page must not invent a season.
     *
     * @return list<array{sign:string,at:string}>
     */
    public function getSolarIngresses(?\DateTimeImmutable $moment = null): array
    {
        $tzName = $this->appTimezone();
        $tz = new \DateTimeZone($tzName);
        $moment ??= new \DateTimeImmutable('now', $tz);

        $bundled = $this->bundledSolarIngresses();
        $cached = $this->readSolarIngressCache();
        $known = $cached !== null
            ? $this->mergeSolarIngresses($bundled, $cached)
            : $bundled;

        if ($this->hasApiKey() && $cached === null) {
            $refreshed = $this->refreshCurrentSolarIngresses($known, $moment);
            if ($refreshed !== []) {
                $known = $this->mergeSolarIngresses($known, $refreshed);
                $this->writeSolarIngressCache($known);
            }
        }

        if (!\App\Support\SolarSeason::covers($moment, $known, $tzName) && $this->hasApiKey()) {
            $filled = $this->fetchSolarIngressesAround($moment);
            if ($filled !== []) {
                $known = $this->mergeSolarIngresses($known, $filled);
                $this->writeSolarIngressCache($known);
            }
        }

        if (!\App\Support\SolarSeason::covers($moment, $known, $tzName)) {
            $stale = $this->readSolarIngressCache(allowExpired: true);
            if ($stale !== null) {
                $known = $this->mergeSolarIngresses($known, $stale);
            }
        }

        return $known;
    }

    /**
     * Daily Horoscope by sun sign — FreeAstroAPI /api/v2/horoscope/daily/sign
     *
     * @return array<string, mixed>
     */
    public function getDailySignHoroscope(string $sign, ?string $date = null, string $lang = 'en'): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta FREE_ASTRO_API_KEY'];
        }

        $sign = strtolower(trim($sign));
        $path = (string) ($this->config['astro_api']['daily_sign_path'] ?? '/api/v2/horoscope/daily/sign');
        $tz = (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');
        $query = [
            'sign' => $sign,
            'date' => $date ?: 'today',
            'tz_str' => $tz,
            'lang' => $lang,
        ];

        $result = $this->curlGet($path, $query, 'application/json');
        if ($result['http_code'] !== 200 || $result['body'] === '') {
            $detail = '';
            if ($result['body'] !== '') {
                $decoded = json_decode($result['body'], true);
                if (is_array($decoded)) {
                    $detail = is_string($decoded['detail'] ?? null)
                        ? (string) $decoded['detail']
                        : (is_string($decoded['message'] ?? null) ? (string) $decoded['message'] : '');
                }
            }
            if ($result['http_code'] === 429) {
                return [
                    'error' => true,
                    'message' => 'El cielo en vivo está ocupado. Esperá un momento y reintentá.',
                    'http_code' => $result['http_code'],
                ];
            }
            $base = $result['error'] !== '' ? $result['error'] : 'Error al consultar el horóscopo';
            return [
                'error' => true,
                'message' => $base,
                'http_code' => $result['http_code'],
            ];
        }

        $data = json_decode($result['body'], true);
        return is_array($data)
            ? $data
            : ['error' => true, 'message' => 'Respuesta inválida'];
    }

    /**
     * Weekly horoscope by sun sign.
     *
     * FreeAstroAPI has no /horoscope/weekly/sign endpoint (verified 2026-12-08).
     * Entry-tier workaround: aggregate GET /api/v2/horoscope/daily/sign for Mon–Sun
     * of the requested week, with a Hostinger-friendly JSON cache under storage/cache/.
     *
     * @return array<string, mixed>
     */
    public function getWeeklySignHoroscope(string $sign, ?string $weekStart = null, string $lang = 'en'): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta FREE_ASTRO_API_KEY'];
        }

        $sign = strtolower(trim($sign));
        $period = $this->resolveWeekPeriod($weekStart);
        $cacheKey = 'weekly-sign-' . preg_replace('/[^a-z]/', '', $sign) . '-' . $period['start'];
        $cached = $this->readJsonCache($cacheKey, $this->weeklySignCacheSeconds());
        if (is_array($cached) && empty($cached['error'])) {
            $cached['_cache'] = 'hit';
            return $cached;
        }

        $days = [];
        $scoreSums = [
            'overall' => 0.0,
            'love' => 0.0,
            'career' => 0.0,
            'money' => 0.0,
            'health' => 0.0,
        ];
        $scoreCounts = [
            'overall' => 0,
            'love' => 0,
            'career' => 0,
            'money' => 0,
            'health' => 0,
        ];
        $overviewBits = [];
        $keywords = [];
        $luckyPool = ['numbers' => [], 'colors' => [], 'times' => []];
        $theme = '';
        $firstError = null;

        foreach ($period['dates'] as $i => $date) {
            if ($i > 0) {
                // Soft pause so Entry-tier rate limits stay happy on cold cache.
                usleep(220_000);
            }
            $raw = $this->getDailySignHoroscope($sign, $date, $lang);
            if (!empty($raw['error'])) {
                $firstError ??= $raw;
                continue;
            }
            $dayData = is_array($raw['data'] ?? null) ? $raw['data'] : $raw;
            if (!is_array($dayData)) {
                continue;
            }

            $content = is_array($dayData['content'] ?? null) ? $dayData['content'] : [];
            $scores = is_array($dayData['scores'] ?? null) ? $dayData['scores'] : [];
            $lucky = is_array($dayData['lucky'] ?? null) ? $dayData['lucky'] : [];
            $text = (string) (
                $content['text']
                ?? $content['overview']
                ?? $content['general']
                ?? $content['summary']
                ?? ''
            );
            if ($text !== '') {
                $overviewBits[] = $text;
            }
            if ($theme === '' && is_string($content['theme'] ?? null) && trim((string) $content['theme']) !== '') {
                $theme = trim((string) $content['theme']);
            }
            if (is_array($content['keywords'] ?? null)) {
                foreach ($content['keywords'] as $kw) {
                    if (is_string($kw) && $kw !== '') {
                        $keywords[$kw] = true;
                    }
                }
            }
            foreach (['overall', 'love', 'career', 'money', 'health'] as $key) {
                if (isset($scores[$key]) && is_numeric($scores[$key])) {
                    $scoreSums[$key] += (float) $scores[$key];
                    $scoreCounts[$key]++;
                }
            }
            if (isset($lucky['number']) && $lucky['number'] !== '' && $lucky['number'] !== null) {
                $luckyPool['numbers'][] = is_array($lucky['number'])
                    ? implode(', ', array_map('strval', $lucky['number']))
                    : (string) $lucky['number'];
            }
            $color = $this->luckyColorLabel($lucky['color'] ?? null);
            if ($color !== '') {
                $luckyPool['colors'][] = $color;
            }
            $time = $this->luckyTimeLabel($lucky);
            if ($time !== '') {
                $luckyPool['times'][] = $time;
            }

            $weekday = (new \DateTimeImmutable($date, new \DateTimeZone($this->appTimezone())))
                ->format('l');
            $dayInsights = [];
            if (is_array($content['supporting_insights'] ?? null)) {
                foreach ($content['supporting_insights'] as $insight) {
                    if (is_string($insight) && trim($insight) !== '') {
                        $dayInsights[] = trim($insight);
                    }
                }
            }

            // Day cards: keep English source for structured ID extraction only (Spanish author rewrites).
            $dayText = $this->stripDailySkyLensOpener($text);
            if ($dayText === '') {
                $dayText = $text;
            }

            $scoreFactors = is_array($dayData['score_factors'] ?? null)
                ? $dayData['score_factors']
                : [];
            $structured = $this->extractWeeklyDayStructure(
                $dayText,
                $scores,
                $scoreFactors,
                $sign
            );

            $days[] = [
                'date' => $date,
                'weekday' => strtolower($weekday),
                'scores' => $scores,
                'structured' => $structured,
                'score_factors' => $scoreFactors,
                'content' => [
                    // English retained only as parse source; WeeklySpanishAuthor replaces for ES UI.
                    'text' => $dayText,
                    'theme' => (string) ($content['theme'] ?? ''),
                    'love' => (string) ($content['love'] ?? ''),
                    'career' => (string) ($content['career'] ?? ''),
                    'money' => (string) ($content['money'] ?? ''),
                    'health' => (string) ($content['health'] ?? ''),
                    'supporting_insights' => $dayInsights,
                    'keywords' => is_array($content['keywords'] ?? null) ? $content['keywords'] : [],
                ],
                'lucky' => $lucky,
            ];
        }

        if ($days === []) {
            return is_array($firstError)
                ? $firstError
                : ['error' => true, 'message' => 'No pudimos armar el horóscopo semanal.'];
        }

        $avgScores = [];
        foreach ($scoreSums as $key => $sum) {
            $n = max(1, $scoreCounts[$key]);
            $avgScores[$key] = (int) round($sum / $n);
        }

        $summary = $overviewBits !== []
            ? $overviewBits[(int) floor(count($overviewBits) / 2)]
            : '';

        // Prefer distinct supporting insights across the week (not the same overview thrice).
        $insightPool = [];
        foreach ($days as $day) {
            $dayContent = is_array($day['content'] ?? null) ? $day['content'] : [];
            foreach (['love', 'career', 'money', 'health'] as $area) {
                $bit = trim((string) ($dayContent[$area] ?? ''));
                if ($bit !== '') {
                    $insightPool[$bit] = true;
                }
            }
            foreach (($dayContent['supporting_insights'] ?? []) as $insight) {
                if (is_string($insight) && trim($insight) !== '') {
                    $insightPool[trim($insight)] = true;
                }
            }
        }
        $insights = array_slice(array_keys($insightPool), 0, 3);
        if ($insights === [] && $overviewBits !== []) {
            // Last resort: spaced samples across the week.
            $pick = [];
            $n = count($overviewBits);
            foreach ([0, (int) floor(($n - 1) / 2), max(0, $n - 1)] as $idx) {
                if (isset($overviewBits[$idx])) {
                    $pick[$overviewBits[$idx]] = true;
                }
            }
            $insights = array_keys($pick);
        }

        // Day cards keep full daily text as English parse source; ES UI never renders it raw.

        $payload = [
            'meta' => [
                'source' => 'weekly_sign_aggregate',
                'provider_endpoint' => '/api/v2/horoscope/daily/sign',
                'note' => 'FreeAstroAPI has no weekly/sign endpoint; week assembled from daily/sign.',
                'week_start' => $period['start'],
                'week_end' => $period['end'],
            ],
            'data' => [
                'sign' => $sign,
                'period' => [
                    'start' => $period['start'],
                    'end' => $period['end'],
                    'days' => count($days),
                ],
                'scores' => $avgScores,
                'content' => [
                    'text' => $summary,
                    'weekly_summary' => $summary,
                    'theme' => $theme,
                    'keywords' => array_keys($keywords),
                    'supporting_insights' => $insights,
                ],
                'lucky' => [
                    'number' => $luckyPool['numbers'][0] ?? null,
                    'color' => $luckyPool['colors'][0] ?? null,
                    'time' => $luckyPool['times'][0] ?? null,
                ],
                'days' => $days,
            ],
        ];

        $this->writeJsonCache($cacheKey, $payload);
        $payload['_cache'] = 'miss';
        return $payload;
    }

    /**
     * Personalized weekly horoscope — FreeAstroAPI POST /api/v3/horoscope/weekly/personal
     *
     * @param array<string, mixed> $birth BirthForm-compatible payload
     * @return array<string, mixed>
     */
    public function getWeeklyPersonalHoroscope(array $birth, ?string $weekStart = null, bool $includeBlocks = true): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta FREE_ASTRO_API_KEY'];
        }

        $path = (string) ($this->config['astro_api']['weekly_personal_path']
            ?? '/api/v3/horoscope/weekly/personal');
        $payload = [
            'birth' => $this->normalizePersonalBirth($birth),
            'include_interpretation_blocks' => $includeBlocks,
            'start_week_on' => 'monday',
            'tz_str' => (string) ($birth['tz_str'] ?? $this->appTimezone()),
        ];
        if (is_string($weekStart) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) {
            $payload['week_start'] = $weekStart;
        } else {
            $payload['date'] = (new \DateTimeImmutable('now', new \DateTimeZone($this->appTimezone())))
                ->format('Y-m-d');
        }

        $timeout = max(45, (int) ($this->config['astro_api']['timeout'] ?? 20));
        $result = $this->curlPost($path, $payload, 'application/json', $timeout);
        if ($result['http_code'] !== 200 || $result['body'] === '') {
            $detail = '';
            if ($result['body'] !== '') {
                $decoded = json_decode($result['body'], true);
                if (is_array($decoded)) {
                    $detail = is_string($decoded['detail'] ?? null)
                        ? (string) $decoded['detail']
                        : (is_string($decoded['message'] ?? null) ? (string) $decoded['message'] : '');
                }
            }
            if ($result['http_code'] === 429) {
                return [
                    'error' => true,
                    'message' => 'El cielo en vivo está ocupado. Esperá un momento y reintentá.',
                    'http_code' => $result['http_code'],
                ];
            }
            $base = $result['error'] !== '' ? $result['error'] : 'Error al consultar el horóscopo personalizado';
            if ($detail !== '') {
                $base .= ': ' . $detail;
            }
            return [
                'error' => true,
                'message' => $base,
                'http_code' => $result['http_code'],
            ];
        }

        $data = json_decode($result['body'], true);
        if (!is_array($data)) {
            return ['error' => true, 'message' => 'Respuesta inválida'];
        }

        return $this->attachPersonalWeeklyStructure($data);
    }

    /**
     * Personalized daily horoscope — FreeAstroAPI POST /api/v3/horoscope/daily/personal
     * Kept as an alternate Entry-tier personal path.
     *
     * @param array<string, mixed> $birth
     * @return array<string, mixed>
     */
    public function getDailyPersonalHoroscope(array $birth, ?string $date = null, bool $includeBlocks = true): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta FREE_ASTRO_API_KEY'];
        }

        $path = (string) ($this->config['astro_api']['daily_personal_path']
            ?? '/api/v3/horoscope/daily/personal');
        $payload = [
            'birth' => $this->normalizePersonalBirth($birth),
            'include_interpretation_blocks' => $includeBlocks,
            'tz_str' => (string) ($birth['tz_str'] ?? $this->appTimezone()),
        ];
        if (is_string($date) && $date !== '') {
            $payload['date'] = $date;
        }

        $timeout = max(45, (int) ($this->config['astro_api']['timeout'] ?? 20));
        $result = $this->curlPost($path, $payload, 'application/json', $timeout);
        if ($result['http_code'] !== 200 || $result['body'] === '') {
            if ($result['http_code'] === 429) {
                return [
                    'error' => true,
                    'message' => 'El cielo en vivo está ocupado. Esperá un momento y reintentá.',
                    'http_code' => $result['http_code'],
                ];
            }
            $base = $result['error'] !== '' ? $result['error'] : 'Error al consultar el horóscopo personalizado';
            return [
                'error' => true,
                'message' => $base,
                'http_code' => $result['http_code'],
            ];
        }

        $data = json_decode($result['body'], true);
        return is_array($data)
            ? $data
            : ['error' => true, 'message' => 'Respuesta inválida'];
    }

    /**
     * Hosted Western AI Chat — FreeAstroAPI /api/v2/western/chat
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function westernChat(array $payload, ?string $idempotencyKey = null): array
    {
        if (!$this->hasApiKey()) {
            return ['error' => true, 'message' => 'Falta FREE_ASTRO_API_KEY'];
        }

        $path = (string) ($this->config['astro_api']['western_chat_path'] ?? '/api/v2/western/chat');
        $timeout = (int) ($this->config['astro_api']['chat_timeout'] ?? 60);
        $headers = [];
        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        $result = $this->curlPost($path, $payload, 'application/json', $timeout, $headers);
        if ($result['http_code'] !== 200 || $result['body'] === '') {
            $detail = '';
            if ($result['body'] !== '') {
                $decoded = json_decode($result['body'], true);
                if (is_array($decoded)) {
                    $detail = is_string($decoded['detail'] ?? null)
                        ? (string) $decoded['detail']
                        : (is_string($decoded['message'] ?? null) ? (string) $decoded['message'] : '');
                }
            }
            $base = $detail !== ''
                ? $detail
                : ($result['error'] !== '' ? $result['error'] : 'Error al consultar el chat');
            return [
                'error' => true,
                'message' => $base,
                'http_code' => $result['http_code'],
            ];
        }

        $data = json_decode($result['body'], true);
        return is_array($data)
            ? $data
            : ['error' => true, 'message' => 'Respuesta inválida', 'http_code' => $result['http_code']];
    }

    /**
     * @return array<string, mixed>
     */
    private function svgRenderOptions(string $preset): array
    {
        return [
            'format' => 'svg',
            'size' => 720,
            'theme_type' => $preset === 'dark' ? 'dark' : 'light',
            'house_system' => 'placidus',
            'zodiac_type' => 'tropical',
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function defaultDisplaySettings(): array
    {
        return [
            'sun' => true,
            'moon' => true,
            'mercury' => true,
            'venus' => true,
            'mars' => true,
            'jupiter' => true,
            'saturn' => true,
            'uranus' => true,
            'neptune' => true,
            'pluto' => true,
            'chiron' => false,
            'north_node' => true,
            'lilith' => false,
        ];
    }

    private function normalizeThemePreset(string $themePreset): string
    {
        $preset = strtolower($themePreset);
        if (in_array($preset, ['light', 'ivory', 'ivory_ink', 'ivory-ink'], true)) {
            return 'ivory-ink';
        }
        return $preset === 'dark' ? 'dark' : 'ivory-ink';
    }

    /**
     * @return array<string, mixed>
     */
    private function chartConfigForPreset(string $preset): array
    {
        if ($preset === 'dark') {
            return [
                'chart_background' => '#010c1d',
                'aspect_circle_background' => '#06101c',
                'custom_planet_color' => '#e4c48a',
                'custom_sign_color' => '#c9a46a',
                'custom_house_color' => '#9aa8bb',
                'custom_sign_bg_color' => '#0a1422',
                'custom_house_bg_color' => '#06101c',
                'planet_color_mode' => 'sign',
                'show_retrograde_markers' => true,
                'retrograde_marker_style' => 'rx',
                'show_aspect_symbols' => false,
                'planet_symbol_scale' => 0.38,
                'sign_symbol_scale' => 0.55,
            ];
        }

        // FreeAstroAPI editorial preset: Ivory Ink
        return [
            'chart_background' => '#F6F1E8',
            'aspect_circle_background' => '#FAF6EE',
            'custom_planet_color' => '#1E1B18',
            'custom_sign_color' => '#6A5B48',
            'custom_house_color' => '#3E362C',
            'custom_sign_bg_color' => '#EFE4D3',
            'custom_house_bg_color' => '#FAF6EE',
            'sign_line_color' => '#3A3128',
            'house_line_color' => '#8C7C68',
            'aspect_conjunction_color' => '#2F2A24',
            'aspect_opposition_color' => '#A1362A',
            'aspect_trine_color' => '#1F4E79',
            'aspect_square_color' => '#8F2B23',
            'aspect_sextile_color' => '#355E8D',
            'aspect_quincunx_color' => '#4D6A3A',
            'show_retrograde_markers' => true,
            'retrograde_marker_style' => 'rx',
            'show_aspect_symbols' => false,
            'planet_symbol_scale' => 0.38,
            'sign_symbol_scale' => 0.55,
        ];
    }

    /**
     * @param array<string, scalar|null> $query
     * @return array{http_code:int,body:string,error:string}
     */
    private function curlGet(string $endpoint, array $query, string $accept): array
    {
        $url = str_starts_with($endpoint, 'http')
            ? $endpoint
            : $this->baseUrl . $endpoint;
        $qs = http_build_query($query);
        if ($qs !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?') . $qs;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['http_code' => 0, 'body' => '', 'error' => 'No se pudo iniciar cURL'];
        }

        $timeout = (int) ($this->config['astro_api']['timeout'] ?? 20);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => [
                'Accept: ' . $accept,
                'x-api-key: ' . $this->apiKey,
            ],
            CURLOPT_TIMEOUT => $timeout,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        return [
            'http_code' => $httpCode,
            'body' => is_string($response) ? $response : '',
            'error' => $curlError,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function request(string $endpoint, array $payload): array
    {
        $result = $this->curlPost($endpoint, $payload, 'application/json');
        if ($result['http_code'] !== 200 || $result['body'] === '') {
            return [
                'error' => true,
                'message' => $result['error'] !== '' ? $result['error'] : 'Error al consultar la API',
                'http_code' => $result['http_code'],
            ];
        }

        $data = json_decode($result['body'], true);

        return is_array($data)
            ? $data
            : ['error' => true, 'message' => 'Respuesta inválida', 'http_code' => $result['http_code']];
    }

    /**
     * Fetch chart SVG with retries + stale-cache fallback (shared by natal/solar/transit).
     *
     * @param array<string, mixed> $payload
     */
    private function fetchChartSvg(string $path, array $payload, string $cacheKey, string $label): ?string
    {
        try {
            $svg = $this->requestSvg($path, $payload);
        } catch (\Throwable $e) {
            if (!empty($this->config['debug'])) {
                error_log('[AstroService] ' . $label . ' failed: ' . $e->getMessage());
            }
            // Prefer a slightly stale wheel over a blank PDF chart page.
            $stale = $this->readChartCache($cacheKey, allowExpired: true);
            if ($stale !== null) {
                return $stale;
            }
            return null;
        }

        if ($svg === '') {
            $stale = $this->readChartCache($cacheKey, allowExpired: true);
            return $stale;
        }

        $ttl = (int) ($this->config['astro_api']['chart_cache_seconds'] ?? 900);
        $this->writeChartCache($cacheKey, $svg, $ttl);
        return $svg;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function requestSvg(string $endpoint, array $payload): string
    {
        $attempts = max(1, (int) ($this->config['astro_api']['svg_retries'] ?? 3));
        $lastError = 'Chart SVG request failed';

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $result = $this->curlPost(
                $endpoint,
                $payload,
                'image/svg+xml, application/json',
                $this->chartSvgTimeout(),
            );
            $code = $result['http_code'];
            $body = $result['body'];

            if ($code === 200 && $body !== '') {
                if (str_contains($body, '<svg')) {
                    // Prefer a non-greedy extract; fall back to full body if PCRE balks on large SVGs.
                    if (preg_match('/<svg\b[\s\S]*?<\/svg>/i', $body, $m)) {
                        return $m[0];
                    }
                    return $body;
                }

                $decoded = json_decode($body, true);
                if (is_array($decoded)) {
                    foreach (['svg', 'data', 'chart'] as $key) {
                        $value = $decoded[$key] ?? null;
                        if (is_string($value) && str_contains($value, '<svg')) {
                            return $value;
                        }
                        // Some responses wrap SVG as data:image/svg+xml;base64,...
                        if (is_string($value) && preg_match('/^data:image\/svg\+xml;base64,(.+)$/s', $value, $bm)) {
                            $decodedSvg = base64_decode($bm[1], true);
                            if (is_string($decodedSvg) && str_contains($decodedSvg, '<svg')) {
                                return $decodedSvg;
                            }
                        }
                    }
                    $msg = $decoded['message'] ?? $decoded['error'] ?? 'Unexpected chart response';
                    $lastError = is_string($msg) ? $msg : 'Unexpected chart response';
                } else {
                    $lastError = 'Chart endpoint did not return SVG.';
                }
            } else {
                $lastError = ($result['error'] !== '' ? $result['error'] : 'Chart SVG request failed')
                    . ' (HTTP ' . $code . ')';
            }

            $retryable = $code === 0 || $code === 408 || $code === 429 || $code >= 500;
            if (!$retryable || $attempt >= $attempts) {
                break;
            }
            // FreeAstroAPI soft rate-limit: 1.5s, 3s, …
            usleep(1_500_000 * $attempt);
        }

        throw new RuntimeException($lastError);
    }

    private function chartSvgTimeout(): int
    {
        return (int) ($this->config['astro_api']['svg_timeout']
            ?? max(45, (int) ($this->config['astro_api']['timeout'] ?? 20)));
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $extraHeaders
     * @return array{http_code:int,body:string,error:string}
     */
    private function curlPost(
        string $endpoint,
        array $payload,
        string $accept,
        ?int $timeout = null,
        array $extraHeaders = [],
    ): array {
        $url = str_starts_with($endpoint, 'http')
            ? $endpoint
            : $this->baseUrl . $endpoint;

        $ch = curl_init($url);
        if ($ch === false) {
            return ['http_code' => 0, 'body' => '', 'error' => 'No se pudo iniciar cURL'];
        }

        $timeout ??= (int) ($this->config['astro_api']['timeout'] ?? 20);
        $headers = [
            'Content-Type: application/json',
            'Accept: ' . $accept,
            'x-api-key: ' . $this->apiKey,
        ];
        foreach ($extraHeaders as $header) {
            if (is_string($header) && $header !== '') {
                $headers[] = $header;
            }
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_TIMEOUT => $timeout,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        return [
            'http_code' => $httpCode,
            'body' => is_string($response) ? $response : '',
            'error' => $curlError,
        ];
    }

    private function chartCacheDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache';
    }

    private function appTimezone(): string
    {
        return (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');
    }

    /**
     * Extract planet id / house / life-area focus from FreeAstroAPI English (IDs only).
     * User-facing Spanish is authored later — never paste theme/method free text.
     *
     * @param array<string, mixed> $scores
     * @param list<mixed> $scoreFactors
     * @return array{planet_id:?string,house:?int,focus:string,kind:string,condition:?string,score:int}
     */
    private function extractWeeklyDayStructure(
        string $englishText,
        array $scores,
        array $scoreFactors,
        string $sign,
    ): array {
        $focus = 'health';
        $best = -1.0;
        foreach (['love', 'career', 'money', 'health'] as $key) {
            if (isset($scores[$key]) && is_numeric($scores[$key]) && (float) $scores[$key] > $best) {
                $best = (float) $scores[$key];
                $focus = $key;
            }
        }
        $score = (int) ($scores[$focus] ?? $scores['overall'] ?? 50);

        $blob = $englishText;
        foreach ($scoreFactors as $factor) {
            if (!is_array($factor)) {
                continue;
            }
            $dim = strtolower((string) ($factor['dimension'] ?? ''));
            if ($dim !== '' && $dim !== 'overall' && $dim === $focus) {
                $reason = is_array($factor['reason'] ?? null) ? $factor['reason'] : [];
                foreach (['main', 'secondary'] as $rk) {
                    if (!empty($reason[$rk]) && is_string($reason[$rk])) {
                        $blob .= ' ' . $reason[$rk];
                    }
                }
            }
        }

        $planetId = null;
        $house = null;
        $kind = 'score_led';
        $condition = null;

        if (preg_match(
            '/\b(?:Your ruler\s+)?([A-Za-z]+)\s+is in a\s+(supportive|challenging)\s+condition from the\s+(\d+)(?:st|nd|rd|th)\s+house,\s+shaping today\'?s\s+([a-z]+)\s+direction/i',
            $blob,
            $m
        )) {
            $planetId = $this->normalizePlanetIdToken($m[1]);
            $condition = strtolower($m[2]);
            $house = (int) $m[3];
            $focus = $this->normalizeFocusToken($m[4], $focus);
            $kind = $condition === 'supportive' ? 'ruler_support' : 'ruler_challenging';
        } elseif (preg_match(
            '/\b([A-Za-z]+)\s+activating your\s+(\d+)(?:st|nd|rd|th)\s+house\s+prioritizes/i',
            $blob,
            $m
        )) {
            $planetId = $this->normalizePlanetIdToken($m[1]);
            $house = (int) $m[2];
            $kind = 'planet_activate';
            if (preg_match('/\bCenter your decisions on\s+([a-z]+)\b/i', $blob, $fm)) {
                $focus = $this->normalizeFocusToken($fm[1], $focus);
            }
        } elseif (preg_match('/\bCenter your decisions on\s+([a-z]+)\b/i', $blob, $fm)) {
            $focus = $this->normalizeFocusToken($fm[1], $focus);
            $kind = 'focus_led';
        }

        if ($planetId === null && preg_match(
            '/\b(Sun|Moon|Mercury|Venus|Mars|Jupiter|Saturn|Uranus|Neptune|Pluto)\b/i',
            $blob,
            $pm
        )) {
            $planetId = $this->normalizePlanetIdToken($pm[1]);
            if ($kind === 'score_led') {
                $kind = 'planet_mention';
            }
        }
        if ($house === null && preg_match('/\b(\d+)(?:st|nd|rd|th)\s+house\b/i', $blob, $hm)) {
            $house = (int) $hm[1];
        }
        if ($house !== null && ($house < 1 || $house > 12)) {
            $house = null;
        }

        return [
            'planet_id' => $planetId,
            'house' => $house,
            'focus' => $focus,
            'kind' => $kind,
            'condition' => $condition,
            'score' => $score,
            'sign' => $sign,
        ];
    }

    private function normalizePlanetIdToken(string $raw): ?string
    {
        $key = strtolower(trim($raw));
        $map = [
            'sun' => 'sun', 'moon' => 'moon', 'mercury' => 'mercury', 'venus' => 'venus',
            'mars' => 'mars', 'jupiter' => 'jupiter', 'saturn' => 'saturn',
            'uranus' => 'uranus', 'neptune' => 'neptune', 'pluto' => 'pluto',
        ];

        return $map[$key] ?? null;
    }

    private function normalizeFocusToken(string $raw, string $fallback): string
    {
        $key = strtolower(trim($raw));
        $map = [
            'love' => 'love', 'career' => 'career', 'work' => 'career',
            'money' => 'money', 'finances' => 'money', 'health' => 'health',
        ];

        return $map[$key] ?? $fallback;
    }

    /**
     * Remove the shared FreeAstroAPI element-lens opener from day-card text.
     * The weekly panorama keeps one full framing sentence; days should open with day-specific copy.
     */
    private function stripDailySkyLensOpener(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return $text;
        }

        $stripped = preg_replace(
            '/^With the Moon in\s+[A-Za-z]+\s*\([^)]+\)\s*,\s*[A-Za-z]+\s+picks up the day\'?s sky through an?\s+[a-z]+\s+lens\.\s*/i',
            '',
            $text
        );
        if (is_string($stripped) && trim($stripped) !== '') {
            return trim($stripped);
        }

        $strippedEs = preg_replace(
            '/^Con la Luna en\s+[^.]+?\)\s*,\s*[A-Za-záéíóúÁÉÍÓÚüÜñÑ]+\s+capta el cielo del día a través de una lente de\s+(?:tierra|fuego|aire|agua)\.\s*/iu',
            '',
            $text
        );
        if (is_string($strippedEs) && trim($strippedEs) !== '') {
            return trim($strippedEs);
        }

        return $text;
    }

    private function weeklySignCacheSeconds(): int
    {
        return (int) ($this->config['astro_api']['weekly_sign_cache_seconds'] ?? 21600);
    }

    /**
     * @return array{start:string,end:string,dates:list<string>}
     */
    private function resolveWeekPeriod(?string $weekStart): array
    {
        $tz = new \DateTimeZone($this->appTimezone());
        if (is_string($weekStart) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) {
            $monday = new \DateTimeImmutable($weekStart, $tz);
        } else {
            $now = new \DateTimeImmutable('now', $tz);
            $monday = $now->modify('monday this week');
        }
        // PHP "monday this week" can jump forward on Sunday depending on locale; normalize.
        if ((int) $monday->format('N') !== 1) {
            $monday = $monday->modify('last monday');
        }

        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $monday->modify('+' . $i . ' day')->format('Y-m-d');
        }

        return [
            'start' => $dates[0],
            'end' => $dates[6],
            'dates' => $dates,
        ];
    }

    /**
     * Attach planet/house/focus/score IDs on personal weekly day slices.
     * English focus_areas stay as parse source only; WeeklySpanishAuthor rewrites UI copy.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function attachPersonalWeeklyStructure(array $payload): array
    {
        $root = &$payload;
        if (isset($payload['data']) && is_array($payload['data'])) {
            $root = &$payload['data'];
        }
        $sign = strtolower((string) ($root['sign'] ?? ''));
        if (!isset($root['personal']['days']) || !is_array($root['personal']['days'])) {
            return $payload;
        }
        foreach ($root['personal']['days'] as $i => $day) {
            if (!is_array($day)) {
                continue;
            }
            $scores = is_array($day['scores'] ?? null) ? $day['scores'] : [];
            $englishBits = [];
            if (is_array($day['focus_areas'] ?? null)) {
                foreach ($day['focus_areas'] as $area) {
                    if (is_string($area) && $area !== '') {
                        $englishBits[] = $area;
                    }
                }
            }
            $structured = $this->extractWeeklyDayStructure(
                implode(' ', $englishBits),
                $scores,
                [],
                $sign
            );
            $transitPlanet = $this->personalDayTransitPlanetId($day);
            if ($transitPlanet !== null) {
                $structured['planet_id'] = $transitPlanet;
                $structured['kind'] = 'planet_mention';
                $structured['condition'] = null;
            }
            $house = $this->personalDayTransitHouse($day);
            if ($house !== null) {
                $structured['house'] = $house;
            }
            $day['structured'] = $structured;
            $root['personal']['days'][$i] = $day;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $day
     */
    private function personalDayTransitPlanetId(array $day): ?string
    {
        $best = null;
        $bestExact = -1;
        $bestScore = -1.0;
        $lists = [];
        if (is_array($day['transits_top'] ?? null)) {
            $lists[] = $day['transits_top'];
        }
        foreach ($lists as $list) {
            foreach ($list as $tr) {
                if (!is_array($tr)) {
                    continue;
                }
                $planet = $tr['transit_planet'] ?? null;
                $token = '';
                if (is_array($planet)) {
                    $token = (string) ($planet['key'] ?? $planet['label'] ?? '');
                } elseif (is_string($planet)) {
                    $token = $planet;
                }
                $id = $this->normalizePlanetIdToken($token);
                if ($id === null) {
                    continue;
                }
                $exact = is_array($tr['exact_hits'] ?? null) && $tr['exact_hits'] !== [] ? 1 : 0;
                $score = isset($tr['score']) && is_numeric($tr['score']) ? (float) $tr['score'] : 0.0;
                if ($exact > $bestExact || ($exact === $bestExact && $score > $bestScore)) {
                    $best = $id;
                    $bestExact = $exact;
                    $bestScore = $score;
                }
            }
        }

        return $best;
    }

    /**
     * @param array<string, mixed> $day
     */
    private function personalDayTransitHouse(array $day): ?int
    {
        $lists = [];
        if (is_array($day['transits_top'] ?? null)) {
            $lists[] = $day['transits_top'];
        }
        foreach ($lists as $list) {
            foreach ($list as $tr) {
                if (!is_array($tr)) {
                    continue;
                }
                foreach (['house', 'natal_house', 'transit_house'] as $key) {
                    if (isset($tr[$key]) && is_numeric($tr[$key])) {
                        $house = (int) $tr[$key];
                        if ($house >= 1 && $house <= 12) {
                            return $house;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $birth
     * @return array<string, mixed>
     */
    private function normalizePersonalBirth(array $birth): array
    {
        $out = [
            'year' => (int) ($birth['year'] ?? 1990),
            'month' => max(1, min(12, (int) ($birth['month'] ?? 1))),
            'day' => max(1, min(31, (int) ($birth['day'] ?? 1))),
            'hour' => max(0, min(23, (int) ($birth['hour'] ?? 12))),
            'minute' => max(0, min(59, (int) ($birth['minute'] ?? 0))),
            'time_known' => array_key_exists('time_known', $birth)
                ? (bool) $birth['time_known']
                : true,
            'tz_str' => (string) ($birth['tz_str'] ?? $this->appTimezone()),
        ];
        $city = trim((string) ($birth['city'] ?? ''));
        $lat = isset($birth['lat']) ? (float) $birth['lat'] : null;
        $lng = isset($birth['lng']) ? (float) $birth['lng'] : null;
        if ($city !== '') {
            $out['city'] = $city;
        }
        if ($lat !== null && $lng !== null) {
            $out['lat'] = $lat;
            $out['lng'] = $lng;
        }
        if ($city === '' && ($lat === null || $lng === null)) {
            $out['city'] = (string) ($this->config['astro_api']['sky_city'] ?? 'Buenos Aires');
            $out['lat'] = (float) ($this->config['astro_api']['sky_lat'] ?? -34.6037);
            $out['lng'] = (float) ($this->config['astro_api']['sky_lng'] ?? -58.3816);
        }

        return $out;
    }

    private function luckyColorLabel(mixed $color): string
    {
        if (is_string($color)) {
            return trim($color);
        }
        if (is_array($color)) {
            if (isset($color['label']) && is_string($color['label'])) {
                return trim((string) $color['label']);
            }
            if (isset($color['key']) && is_string($color['key'])) {
                return trim((string) $color['key']);
            }
            return trim(implode(', ', array_map('strval', $color)));
        }

        return '';
    }

    /**
     * @param array<string, mixed> $lucky
     */
    private function luckyTimeLabel(array $lucky): string
    {
        if (isset($lucky['time']) && is_string($lucky['time']) && trim($lucky['time']) !== '') {
            return trim((string) $lucky['time']);
        }
        $window = $lucky['time_window'] ?? null;
        if (is_array($window)) {
            if (isset($window['display']) && is_string($window['display'])) {
                return trim((string) $window['display']);
            }
            $start = (string) ($window['start'] ?? '');
            $end = (string) ($window['end'] ?? '');
            if ($start !== '' && $end !== '') {
                return $start . ' - ' . $end;
            }
        }

        return '';
    }

    /** @return array<string, mixed>|null */
    private function readJsonCache(string $basename, int $ttlSeconds): ?array
    {
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $basename) ?: 'cache';
        $path = $this->chartCacheDir() . '/' . $safe . '.json';
        if (!is_readable($path)) {
            return null;
        }
        if ($ttlSeconds > 0) {
            $age = time() - (int) @filemtime($path);
            if ($age > $ttlSeconds) {
                return null;
            }
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : null;
    }

    /** @param array<string, mixed> $payload */
    private function writeJsonCache(string $basename, array $payload): void
    {
        $dir = $this->chartCacheDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $basename) ?: 'cache';
        $copy = $payload;
        unset($copy['_cache']);
        @file_put_contents(
            $dir . '/' . $safe . '.json',
            json_encode($copy, JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    /**
     * @return list<array{sign:string,at:string}>
     */
    private function bundledSolarIngresses(): array
    {
        $path = dirname(__DIR__, 2) . '/config/solar_ingress.php';
        if (!is_readable($path)) {
            return [];
        }
        $config = require $path;
        if (!is_array($config) || !is_array($config['ingresses'] ?? null)) {
            return [];
        }

        $rows = [];
        foreach ($config['ingresses'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sign = strtolower(trim((string) ($row['sign'] ?? '')));
            $at = trim((string) ($row['at'] ?? ''));
            if ($sign === '' || $at === '') {
                continue;
            }
            $rows[] = ['sign' => $sign, 'at' => $at];
        }

        return $rows;
    }

    /**
     * Refresh the ingress that opened the current season and the next one.
     *
     * @param list<array{sign:string,at:string}> $bundled
     * @return list<array{sign:string,at:string}>
     */
    private function refreshCurrentSolarIngresses(array $bundled, ?\DateTimeImmutable $moment = null): array
    {
        $tzName = $this->appTimezone();
        $tz = new \DateTimeZone($tzName);
        $now = ($moment ?? new \DateTimeImmutable('now', $tz))->setTimezone($tz);
        $parsed = [];
        foreach ($bundled as $i => $row) {
            try {
                $parsed[] = [
                    'index' => $i,
                    'sign' => $row['sign'],
                    'at' => (new \DateTimeImmutable($row['at']))->setTimezone($tz),
                ];
            } catch (\Exception) {
                continue;
            }
        }

        $current = null;
        $next = null;
        foreach ($parsed as $i => $row) {
            if ($row['at'] <= $now) {
                $current = $row;
                $next = $parsed[$i + 1] ?? null;
            }
        }
        if ($current === null) {
            $next = $parsed[0] ?? null;
        }

        $targets = [];
        if ($current !== null) {
            $targets[] = $current;
        }
        if ($next !== null) {
            $targets[] = $next;
        }

        $found = [];
        foreach ($targets as $target) {
            $live = $this->fetchSunIngressNear($target['at'], $target['sign'], $tzName);
            if ($live !== null) {
                $found[] = $live;
            }
        }

        return $found;
    }

    /**
     * Fill a missing year from sky-events. Date hints only choose query days;
     * stored times come from the API response.
     *
     * @return list<array{sign:string,at:string}>
     */
    private function fetchSolarIngressesAround(\DateTimeImmutable $moment): array
    {
        $tzName = $this->appTimezone();
        $year = (int) $moment->setTimezone(new \DateTimeZone($tzName))->format('Y');
        $found = [];
        foreach ([$year - 1, $year, $year + 1] as $scanYear) {
            $yearRows = $this->fetchSolarIngressesForYear($scanYear, $tzName);
            // A partial year could skip a sign and keep the previous season too long.
            if (count($yearRows) < 12) {
                continue;
            }
            foreach ($yearRows as $row) {
                $found[] = $row;
            }
        }

        return $found;
    }

    /**
     * @return list<array{sign:string,at:string}>
     */
    private function fetchSolarIngressesForYear(int $year, string $timezone): array
    {
        $cachePath = $this->chartCacheDir() . '/solar-ingress-' . $year . '.json';
        if (is_readable($cachePath)) {
            $raw = file_get_contents($cachePath);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data) && is_array($data['ingresses'] ?? null) && $data['ingresses'] !== []) {
                $rows = [];
                foreach ($data['ingresses'] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $sign = strtolower(trim((string) ($row['sign'] ?? '')));
                    $at = trim((string) ($row['at'] ?? ''));
                    if ($sign !== '' && $at !== '') {
                        $rows[] = ['sign' => $sign, 'at' => $at];
                    }
                }
                if (count($rows) >= 12) {
                    return $rows;
                }
            }
        }

        $found = [];
        $seen = [];
        foreach (\App\Support\SolarIngressHint::datesForYear($year, $timezone) as $hint) {
            $hintAt = new \DateTimeImmutable($hint['date'] . ' 12:00:00', new \DateTimeZone($timezone));
            $live = $this->fetchSunIngressNear($hintAt, $hint['sign'], $timezone);
            if ($live === null) {
                continue;
            }
            $key = $live['sign'] . '|' . $live['at'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $found[] = $live;
            usleep(200000);
        }

        if (count($found) >= 12) {
            $dir = $this->chartCacheDir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents(
                $cachePath,
                json_encode(['ingresses' => $found], JSON_UNESCAPED_UNICODE)
            );
        }

        return $found;
    }

    /**
     * @return array{sign:string,at:string}|null
     */
    private function fetchSunIngressNear(\DateTimeImmutable $hint, string $sign, string $timezone): ?array
    {
        $api = $this->config['astro_api'] ?? [];
        $path = (string) ($api['sky_events_path'] ?? '/api/v1/sky-events');
        $want = strtolower($sign);

        foreach ([-1, 0, 1] as $delta) {
            $date = $hint->modify(($delta >= 0 ? '+' : '') . $delta . ' day')->format('Y-m-d');
            $result = $this->curlGet($path, [
                'date' => $date,
                'timezone' => $timezone,
                'include_ingresses' => 'true',
                'include_exact_hits' => 'false',
                'include_moon' => 'false',
                'include_retrogrades' => 'false',
                'include_lunations' => 'false',
            ], 'application/json');
            if ($result['http_code'] !== 200 || $result['body'] === '') {
                if (!empty($this->config['debug'])) {
                    error_log('[AstroService] sky-events failed for ' . $date . ' HTTP ' . $result['http_code']);
                }
                continue;
            }
            $data = json_decode($result['body'], true);
            if (!is_array($data) || !is_array($data['events'] ?? null)) {
                continue;
            }
            foreach ($data['events'] as $event) {
                if (!is_array($event)) {
                    continue;
                }
                if (($event['type'] ?? '') !== 'planet_ingress') {
                    continue;
                }
                if (strtolower((string) ($event['body'] ?? '')) !== 'sun') {
                    continue;
                }
                $eventSign = strtolower((string) ($event['sign'] ?? ''));
                $at = trim((string) ($event['exact_time'] ?? ''));
                if ($eventSign !== $want || $at === '') {
                    continue;
                }
                return ['sign' => $eventSign, 'at' => $at];
            }
        }

        return null;
    }

    /**
     * @param list<array{sign:string,at:string}> $base
     * @param list<array{sign:string,at:string}> $overlay
     * @return list<array{sign:string,at:string}>
     */
    private function mergeSolarIngresses(array $base, array $overlay): array
    {
        $byKey = [];
        foreach ($base as $row) {
            $byKey[$this->solarIngressKey($row)] = $row;
        }
        foreach ($overlay as $row) {
            $sign = strtolower(trim((string) ($row['sign'] ?? '')));
            $at = trim((string) ($row['at'] ?? ''));
            if ($sign === '' || $at === '') {
                continue;
            }
            $normalized = ['sign' => $sign, 'at' => $at];
            $byKey[$this->solarIngressKey($normalized)] = $normalized;
        }

        $merged = array_values($byKey);
        usort($merged, static function (array $a, array $b): int {
            return strcmp($a['at'], $b['at']);
        });

        return $merged;
    }

    /** @param array{sign:string,at:string} $row */
    private function solarIngressKey(array $row): string
    {
        try {
            $year = (new \DateTimeImmutable($row['at']))->format('Y');
        } catch (\Exception) {
            $year = substr($row['at'], 0, 4);
        }

        return strtolower($row['sign']) . '-' . $year;
    }

    /** @return list<array{sign:string,at:string}>|null */
    private function readSolarIngressCache(bool $allowExpired = false): ?array
    {
        $path = $this->solarIngressCachePath();
        if (!is_readable($path)) {
            return null;
        }
        $ttl = $this->solarIngressCacheSeconds();
        $age = time() - (int) filemtime($path);
        if (!$allowExpired && $ttl > 0 && $age > $ttl) {
            return null;
        }
        if ($allowExpired && $age > 31_536_000) {
            return null;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !is_array($data['ingresses'] ?? null)) {
            return null;
        }

        $rows = [];
        foreach ($data['ingresses'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sign = strtolower(trim((string) ($row['sign'] ?? '')));
            $at = trim((string) ($row['at'] ?? ''));
            if ($sign === '' || $at === '') {
                continue;
            }
            $rows[] = ['sign' => $sign, 'at' => $at];
        }

        return $rows === [] ? null : $rows;
    }

    /** @param list<array{sign:string,at:string}> $ingresses */
    private function writeSolarIngressCache(array $ingresses): void
    {
        if ($this->solarIngressCacheSeconds() <= 0) {
            return;
        }
        $dir = $this->chartCacheDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $this->solarIngressCachePath(),
            json_encode(['ingresses' => $ingresses], JSON_UNESCAPED_UNICODE)
        );
    }

    private function solarIngressCacheSeconds(): int
    {
        return (int) ($this->config['astro_api']['solar_ingress_cache_seconds'] ?? 2_592_000);
    }

    private function solarIngressCachePath(): string
    {
        return $this->chartCacheDir() . '/solar-ingress.json';
    }

    private function chineseCalendarCacheSeconds(): int
    {
        return (int) ($this->config['astro_api']['chinese_calendar_cache_seconds']
            ?? 86400);
    }

    private function chineseCalendarCachePath(string $date): string
    {
        return $this->chartCacheDir() . '/chinese-cal-' . $date . '.json';
    }

    /** @return array<string, mixed>|null */
    private function readChineseCalendarCache(string $date, bool $allowExpired = false): ?array
    {
        $path = $this->chineseCalendarCachePath($date);
        if (!is_readable($path)) {
            return null;
        }
        $ttl = $this->chineseCalendarCacheSeconds();
        $age = time() - (int) filemtime($path);
        if (!$allowExpired && $ttl > 0 && $age > $ttl) {
            return null;
        }
        // Hard ceiling for stale recovery: 30 days (calendar is date-stable).
        if ($allowExpired && $age > 2_592_000) {
            return null;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /** @param array<string, mixed> $data */
    private function writeChineseCalendarCache(string $date, array $data): void
    {
        if ($this->chineseCalendarCacheSeconds() <= 0) {
            return;
        }
        $dir = $this->chartCacheDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = $data;
        unset($payload['_cache'], $payload['error'], $payload['message'], $payload['http_code']);
        @file_put_contents(
            $this->chineseCalendarCachePath($date),
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );
    }

    private function readChartCache(string $fileName, bool $allowExpired = false): ?string
    {
        $path = $this->chartCacheDir() . '/' . $fileName;
        if (!is_readable($path)) {
            return null;
        }
        $ttl = (int) ($this->config['astro_api']['chart_cache_seconds'] ?? 900);
        $age = time() - (int) filemtime($path);
        if (!$allowExpired && $ttl > 0 && $age > $ttl) {
            return null;
        }
        // Hard ceiling for stale recovery: 6 hours (same as sky cache).
        if ($allowExpired && $age > 21600) {
            return null;
        }
        $svg = file_get_contents($path);
        return is_string($svg) && str_contains($svg, '<svg') ? $svg : null;
    }

    private function writeChartCache(string $fileName, string $svg, int $ttl): void
    {
        if ($ttl <= 0) {
            return;
        }
        $dir = $this->chartCacheDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/' . $fileName, $svg);
    }

    private function skyCacheSeconds(): int
    {
        return (int) ($this->config['astro_api']['sky_cache_seconds']
            ?? $this->config['astro_api']['chart_cache_seconds']
            ?? 900);
    }

    /** Round to 15-minute buckets so concurrent page hits share one ephemeris call. */
    private function skyCacheMoment(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        $ts = $moment->getTimestamp();
        $bucket = (int) (floor($ts / 900) * 900);
        return $moment->setTimestamp($bucket);
    }

    private function skyCachePath(\DateTimeImmutable $moment): string
    {
        $key = 'sky-' . $moment->setTimezone(new \DateTimeZone('UTC'))->format('Ymd-Hi');
        return $this->chartCacheDir() . '/' . $key . '.json';
    }

    private function readSkyCache(\DateTimeImmutable $moment, bool $allowExpired = false): ?DailySky
    {
        $path = $this->skyCachePath($moment);
        if (!is_readable($path)) {
            // Also accept any recent sky-*.json when allowing expired (429 recovery).
            if (!$allowExpired) {
                return null;
            }
            $dir = $this->chartCacheDir();
            if (!is_dir($dir)) {
                return null;
            }
            $files = glob($dir . '/sky-*.json') ?: [];
            if ($files === []) {
                return null;
            }
            usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
            $path = $files[0];
        }

        $ttl = $this->skyCacheSeconds();
        $age = time() - (int) filemtime($path);
        if (!$allowExpired && $ttl > 0 && $age > $ttl) {
            return null;
        }
        // Hard ceiling for stale recovery: 6 hours.
        if ($allowExpired && $age > 21600) {
            return null;
        }

        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }
        return $this->dailySkyFromCacheArray($data);
    }

    private function writeSkyCache(\DateTimeImmutable $moment, DailySky $sky): void
    {
        if ($this->skyCacheSeconds() <= 0 || $sky->source !== 'api') {
            return;
        }
        $dir = $this->chartCacheDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->skyCachePath($moment), json_encode($sky->toArray(), JSON_UNESCAPED_UNICODE));
    }

    /** @param array<string, mixed> $data */
    private function dailySkyFromCacheArray(array $data): ?DailySky
    {
        try {
            $moment = new \DateTimeImmutable((string) ($data['moment'] ?? 'now'));
            $phaseRaw = is_array($data['lunar_phase'] ?? null) ? $data['lunar_phase'] : [];
            $phase = new LunarPhase(
                name: (string) ($phaseRaw['name'] ?? 'Unknown'),
                phaseAngleDeg: (float) ($phaseRaw['phase_angle_deg'] ?? 0),
                isWaxing: (bool) ($phaseRaw['is_waxing'] ?? true),
                slug: (string) ($phaseRaw['slug'] ?? 'unknown'),
            );
            $bodies = [];
            foreach (($data['bodies'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $bodies[] = new PlanetPosition(
                    id: (string) ($row['id'] ?? ''),
                    name: (string) ($row['name'] ?? ''),
                    sign: (string) ($row['sign'] ?? ''),
                    signId: (string) ($row['sign_id'] ?? ''),
                    degree: (float) ($row['degree'] ?? 0),
                    retrograde: (bool) ($row['retrograde'] ?? false),
                    positionText: isset($row['position_text']) ? (string) $row['position_text'] : null,
                    absPos: isset($row['abs_pos']) ? (float) $row['abs_pos'] : null,
                );
            }
            if ($bodies === []) {
                return null;
            }
            $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];
            $meta['cache'] = 'hit';
            return new DailySky(
                moment: $moment,
                bodies: $bodies,
                lunarPhase: $phase,
                source: 'api',
                meta: $meta,
            );
        } catch (\Throwable) {
            return null;
        }
    }

    private function fetchDailySkyFromApi(\DateTimeImmutable $moment): DailySky
    {
        $api = $this->config['astro_api'] ?? [];
        $bodiesList = $api['bodies'] ?? [
            'Sun', 'Moon', 'Mercury', 'Venus', 'Mars',
            'Jupiter', 'Saturn', 'Uranus', 'Neptune', 'Pluto',
        ];
        $path = (string) ($api['ephemeris_path'] ?? '/api/v1/ephemeris/calculate');
        $start = $moment->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        $raw = $this->request($path, $this->ephemerisPayload($moment, $bodiesList));
        if (!empty($raw['error'])) {
            $msg = is_string($raw['message'] ?? null) ? $raw['message'] : 'Ephemeris API error';
            throw new RuntimeException($msg . (isset($raw['http_code']) ? ' (HTTP ' . $raw['http_code'] . ')' : ''));
        }

        $data = $raw['data'] ?? $raw;
        if (!isset($data['bodies']) || !is_array($data['bodies'])) {
            throw new RuntimeException('Unexpected ephemeris response: missing bodies.');
        }

        $bodies = [];
        foreach ($bodiesList as $name) {
            $row = $data['bodies'][$name] ?? null;
            if (!is_array($row)) {
                continue;
            }
            $bodies[] = new PlanetPosition(
                id: (string) ($row['id'] ?? strtolower($name)),
                name: (string) ($row['name'] ?? $name),
                sign: (string) ($row['sign'] ?? 'Unknown'),
                signId: (string) ($row['sign_id'] ?? strtolower((string) ($row['sign'] ?? 'unknown'))),
                degree: (float) ($row['degree_in_sign'] ?? $row['pos'] ?? 0),
                retrograde: (bool) ($row['retrograde'] ?? false),
                positionText: isset($row['position_text']) ? (string) $row['position_text'] : null,
                absPos: isset($row['abs_pos']) ? (float) $row['abs_pos'] : null,
            );
        }

        if ($bodies === []) {
            throw new RuntimeException('Ephemeris response had no parseable bodies.');
        }

        $phaseRaw = $data['astrology']['moon_phase'] ?? null;
        $lunarPhase = $this->normalizeLunarPhase(
            is_array($phaseRaw) ? $phaseRaw : null,
            $this->findBodyAbs($bodies, 'Sun'),
            $this->findBodyAbs($bodies, 'Moon'),
        );

        return new DailySky(
            moment: $moment,
            bodies: $bodies,
            lunarPhase: $lunarPhase,
            source: 'api',
            meta: [
                'provider' => 'FreeAstroAPI',
                'endpoint' => $path,
                'timestamp' => $data['timestamp'] ?? $start,
                'notable' => $data['astrology']['notable_conditions'] ?? [],
            ],
        );
    }

    /**
     * Documented FreeAstroAPI ephemeris JSON snapshot payload.
     *
     * @param list<string> $bodiesList
     * @return array<string, mixed>
     */
    private function ephemerisPayload(\DateTimeImmutable $moment, array $bodiesList): array
    {
        return [
            'start' => $moment->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'bodies' => $bodiesList,
            'format' => 'json',
            'zodiac_type' => 'tropical',
            'include_moon_void_of_course' => true,
        ];
    }

    /**
     * @param array<string, mixed> $birthData
     * @return array<string, mixed>
     */
    private function normalizeNatalPayload(array $birthData): array
    {
        // Simple shape: date + time + lat/lng
        if (isset($birthData['date'], $birthData['time'], $birthData['latitude'], $birthData['longitude'])) {
            return [
                'date' => (string) $birthData['date'],
                'time' => (string) $birthData['time'],
                'latitude' => (float) $birthData['latitude'],
                'longitude' => (float) $birthData['longitude'],
                'house_system' => $birthData['house_system'] ?? 'P',
            ];
        }

        // Rich shape used by the natal UI stub / future form
        $body = [
            'name' => $birthData['name'] ?? 'Subject',
            'year' => (int) $birthData['year'],
            'month' => (int) $birthData['month'],
            'day' => (int) $birthData['day'],
            'time_known' => (bool) ($birthData['time_known'] ?? true),
            'hour' => (int) ($birthData['hour'] ?? 12),
            'minute' => (int) ($birthData['minute'] ?? 0),
            'city' => (string) ($birthData['city'] ?? ''),
            'tz_str' => $birthData['tz_str'] ?? 'AUTO',
            'house_system' => $birthData['house_system'] ?? 'placidus',
            'zodiac_type' => $birthData['zodiac_type'] ?? 'tropical',
            'response_format' => 'full',
        ];

        if (isset($birthData['lat'], $birthData['lng'])) {
            $body['lat'] = (float) $birthData['lat'];
            $body['lng'] = (float) $birthData['lng'];
        }

        return $body;
    }

    private function mockDailySky(\DateTimeImmutable $moment): DailySky
    {
        $doy = (int) $moment->format('z');
        $hour = (int) $moment->format('G');

        $signs = [
            'Aries', 'Taurus', 'Gemini', 'Cancer', 'Leo', 'Virgo',
            'Libra', 'Scorpio', 'Sagittarius', 'Capricorn', 'Aquarius', 'Pisces',
        ];

        $seedBodies = [
            'Sun' => 0, 'Moon' => 3, 'Mercury' => 1, 'Venus' => 2, 'Mars' => 4,
            'Jupiter' => 5, 'Saturn' => 6, 'Uranus' => 7, 'Neptune' => 8, 'Pluto' => 9,
        ];

        $bodies = [];
        $index = 0;
        foreach ($seedBodies as $name => $offset) {
            $signIndex = ($doy + $offset + intdiv($hour, 6)) % 12;
            $degree = fmod(($doy * (1.2 + $offset * 0.17) + $hour * 0.4 + $index * 7.3), 30.0);
            $retrograde = in_array($name, ['Mercury', 'Jupiter', 'Uranus'], true)
                && (($doy + $offset) % 9 === 0);

            $sign = $signs[$signIndex];
            $bodies[] = new PlanetPosition(
                id: strtolower($name),
                name: $name,
                sign: $sign,
                signId: strtolower($sign),
                degree: round($degree, 3),
                retrograde: $retrograde,
                absPos: round($signIndex * 30 + $degree, 3),
            );
            $index++;
        }

        $sunAbs = $this->findBodyAbs($bodies, 'Sun') ?? 0.0;
        $moonAbs = $this->findBodyAbs($bodies, 'Moon') ?? 0.0;
        $lunarPhase = $this->normalizeLunarPhase(null, $sunAbs, $moonAbs);

        return new DailySky(
            moment: $moment,
            bodies: $bodies,
            lunarPhase: $lunarPhase,
            source: 'mock',
            meta: [
                'provider' => 'local-mock',
                'note' => 'Set FREEASTROAPI_KEY in .env for live FreeAstroAPI ephemeris.',
            ],
        );
    }

    /** @param list<PlanetPosition> $bodies */
    private function findBodyAbs(array $bodies, string $name): ?float
    {
        foreach ($bodies as $body) {
            if (strcasecmp($body->name, $name) === 0) {
                return $body->absPos;
            }
        }
        return null;
    }

    /** @param array<string, mixed>|null $phaseRaw */
    private function normalizeLunarPhase(?array $phaseRaw, ?float $sunAbs, ?float $moonAbs): LunarPhase
    {
        if (is_array($phaseRaw) && isset($phaseRaw['name'])) {
            $name = (string) $phaseRaw['name'];
            $angle = (float) ($phaseRaw['phase_angle_deg'] ?? 0);
            $waxing = (bool) ($phaseRaw['is_waxing'] ?? ($angle < 180));
            return new LunarPhase(
                name: $name,
                phaseAngleDeg: $angle,
                isWaxing: $waxing,
                slug: $this->slugifyPhase($name),
            );
        }

        $angle = 0.0;
        if ($sunAbs !== null && $moonAbs !== null) {
            $angle = fmod(($moonAbs - $sunAbs) + 360.0, 360.0);
        }

        $name = match (true) {
            $angle < 22.5 || $angle >= 337.5 => 'New Moon',
            $angle < 67.5 => 'Waxing Crescent',
            $angle < 112.5 => 'First Quarter',
            $angle < 157.5 => 'Waxing Gibbous',
            $angle < 202.5 => 'Full Moon',
            $angle < 247.5 => 'Waning Gibbous',
            $angle < 292.5 => 'Last Quarter',
            default => 'Waning Crescent',
        };

        return new LunarPhase(
            name: $name,
            phaseAngleDeg: round($angle, 3),
            isWaxing: $angle < 180,
            slug: $this->slugifyPhase($name),
        );
    }

    private function slugifyPhase(string $name): string
    {
        $slug = strtolower($name);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? 'phase';
        return trim($slug, '-');
    }
}
