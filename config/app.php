<?php

declare(strict_types=1);

$env = static function (string $key, mixed $default = null): mixed {
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    return $value;
};

// Prefer FREE_ASTRO_API_KEY (FreeAstroAPI /llms.txt integration name).
$apiKey = $env('FREE_ASTRO_API_KEY')
    ?? $env('FREEASTROAPI_KEY')
    ?? $env('FREEASTRO_API_KEY');

return [
    'name' => (string) $env('APP_NAME', 'Astro-lógica'),
    'env' => (string) $env('APP_ENV', 'local'),
    'debug' => filter_var($env('APP_DEBUG', true), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) $env('APP_URL', 'http://127.0.0.1:8080'), '/'),
    'timezone' => (string) $env('APP_TIMEZONE', 'America/Argentina/Buenos_Aires'),
    'tagline' => 'Con los Pies en la Tierra y el Corazón en las Estrellas',

    'astro_api' => [
        'base_url' => rtrim((string) $env('FREEASTROAPI_BASE_URL', 'https://api.freeastroapi.com'), '/'),
        'api_key' => $apiKey ? (string) $apiKey : null,
        'timeout' => 20,
        // Chart SVG endpoints are heavier (solar/transit) and rate-limited; allow longer waits + retries.
        'svg_timeout' => (int) $env('ASTRO_SVG_TIMEOUT', 45),
        'svg_retries' => (int) $env('ASTRO_SVG_RETRIES', 3),
        'ephemeris_path' => '/api/v1/ephemeris/calculate',
        'natal_path' => '/api/v1/natal/calculate',
        'chart_svg_path' => '/api/v1/natal/chart/',
        'solar_return_svg_path' => '/api/v1/natal/chart/solar-return',
        'transit_svg_path' => '/api/v1/natal/chart/transits',
        'synastry_svg_path' => '/api/v1/natal/chart/synastry',
        'composite_svg_path' => '/api/v1/natal/chart/composite',
        'transits_path' => '/api/v1/transits/calculate',
        'solar_return_path' => '/api/v1/western/solar/calculate',
        'synastry_path' => '/api/v2/western/synastry',
        'daily_sign_path' => '/api/v2/horoscope/daily/sign',
        // FreeAstroAPI has no weekly/sign; weekly-by-sign aggregates daily/sign (cached).
        'weekly_personal_path' => '/api/v3/horoscope/weekly/personal',
        'daily_personal_path' => '/api/v3/horoscope/daily/personal',
        'weekly_sign_cache_seconds' => (int) $env('ASTRO_WEEKLY_SIGN_CACHE_SECONDS', 21600),
        'chinese_calendar_path' => '/api/v1/chinese/calendar',
        'sky_events_path' => '/api/v1/sky-events',
        // Sun ingress instants are stable; refresh the live overlay monthly.
        'solar_ingress_cache_seconds' => (int) $env('ASTRO_SOLAR_INGRESS_CACHE_SECONDS', 2592000),
        'western_chat_path' => '/api/v2/western/chat',
        'chat_timeout' => (int) $env('ASTRO_CHAT_TIMEOUT', 60),
        // Chinese calendar is date-stable; cache a full day to spare Entry quota.
        'chinese_calendar_cache_seconds' => (int) $env('ASTRO_CHINESE_CACHE_SECONDS', 86400),
        'bodies' => [
            'Sun', 'Moon', 'Mercury', 'Venus', 'Mars',
            'Jupiter', 'Saturn', 'Uranus', 'Neptune', 'Pluto',
        ],
        // Default location for "Cielo del día" wheel (Buenos Aires)
        'sky_city' => (string) $env('ASTRO_SKY_CITY', 'Buenos Aires'),
        'sky_lat' => (float) $env('ASTRO_SKY_LAT', -34.6037),
        'sky_lng' => (float) $env('ASTRO_SKY_LNG', -58.3816),
        'chart_cache_seconds' => (int) $env('ASTRO_CHART_CACHE_SECONDS', 900),
        // Ephemeris cache for Cielo del día / Inicio (avoids 429 → DATOS DEMO).
        'sky_cache_seconds' => (int) $env('ASTRO_SKY_CACHE_SECONDS', 900),
    ],

    'database' => require __DIR__ . '/database.php',

    // Chat pack: Mercado Pago Checkout Pro. Secrets stay in .env — never commit real values.
    'chat_pack' => [
        'unlock_token' => (string) $env('UNLOCK_TOKEN', ''),
        'mp_access_token' => (string) $env('MP_ACCESS_TOKEN', ''),
        'mp_public_key' => (string) $env('MP_PUBLIC_KEY', ''),
        'mp_webhook_secret' => (string) $env('MP_WEBHOOK_SECRET', ''),
        'contact_email' => (string) $env('PACK_CONTACT_EMAIL', 'astro.logica.uge@gmail.com'),
        // Anchor: ARS = round(dólar oficial × PACK_PRICE_USD). PACK_PRICE_ARS is fallback only.
        'price_usd' => (string) $env('PACK_PRICE_USD', '1.25'),
        'price_ars' => (string) $env('PACK_PRICE_ARS', '2050'),
        'currency' => strtoupper((string) $env('PACK_CURRENCY', 'ARS')),
        'queries' => (int) $env('PACK_QUERIES', 3),
        'fx_cache_seconds' => (int) $env('PACK_FX_CACHE_SECONDS', 1800),
    ],

    // Visitor feedback emails (bugs / suggestions). Default inbox matches PACK_CONTACT_EMAIL.
    'feedback_mail' => [
        // mail = PHP mail(); smtp = Hostinger SMTP (or any SMTP) via env below.
        'driver' => strtolower((string) $env('MAIL_DRIVER', $env('MAIL_MAILER', 'mail'))),
        'to' => (string) $env('FEEDBACK_TO_EMAIL', $env('PACK_CONTACT_EMAIL', 'astro.logica.uge@gmail.com')),
        'from_address' => (string) $env('MAIL_FROM_ADDRESS', 'noreply@astro-logica.local'),
        'from_name' => (string) $env('MAIL_FROM_NAME', 'Astro-lógica'),
        'host' => (string) $env('MAIL_HOST', ''),
        'port' => (int) $env('MAIL_PORT', 587),
        'username' => (string) $env('MAIL_USERNAME', ''),
        'password' => (string) $env('MAIL_PASSWORD', ''),
        'encryption' => strtolower((string) $env('MAIL_ENCRYPTION', 'tls')), // tls | ssl | (empty)
        'timeout' => (int) $env('MAIL_TIMEOUT', 20),
    ],

    // Productos dropdown.
    // Visible items: /productos and Linktree https://linktr.ee/astrologica.witch
    // (no share-tracking query). Do not point Linktree at Mercado Libre.
    // Do not describe Linktree as tarot-only; Euge maintains Linktree contents herself.
    // Pinterest profile: https://www.pinterest.com/astrologicauge/
    // (no invite_code or sender query). Keep this URL prepared and hidden
    // in the Productos dropdown until Euge asks to show it.
    // Pack checkout remains on /productos.
    'productos_menu' => [
        'linktree_url' => (string) $env('LINKTREE_URL', $env('TAROT_OUTBOUND_URL', 'https://linktr.ee/astrologica.witch')),
        'pinterest_url' => (string) $env('PINTEREST_URL', 'https://www.pinterest.com/astrologicauge/'),
    ],

    // Home season podcast. Clean show URL only (no share-tracking query).
    // Embed the show, not a single episode, so new episodes stay at the top.
    'season_podcast' => [
        'show_url' => (string) $env('SPOTIFY_SHOW_URL', 'https://open.spotify.com/show/15wEyrB3EtGu9RKdWaVQ0M'),
    ],

    // Natal gift popup. Preview forces the winner modal without touching the real ledger
    // or spending a FreeAstroAPI natal-report credit. Turn off with NATAL_GIFT_PREVIEW=0.
    'natal_gift' => [
        'preview' => filter_var($env('NATAL_GIFT_PREVIEW', false), FILTER_VALIDATE_BOOLEAN),
        // Dry run writes the handoff locally. It does not call the report API or send mail.
        'delivery_dry_run' => filter_var($env('NATAL_GIFT_DELIVERY_DRY_RUN', false), FILTER_VALIDATE_BOOLEAN),
        // After thanks, keep checking until the English report is ready and mailed.
        'poll_seconds' => max(0, (int) $env('NATAL_GIFT_POLL_SECONDS', 15)),
        'watch_seconds' => max(0, (int) $env('NATAL_GIFT_WATCH_SECONDS', 720)),
        // Later page loads retry unfinished deliveries at most this often.
        'retry_interval_seconds' => max(0, (int) $env('NATAL_GIFT_RETRY_INTERVAL_SECONDS', 15)),
    ],

    // FreeAstroAPI natal psychological_report PDF footer + branding logo.
    'psychological_report' => require __DIR__ . '/psychological_report.php',

    // Natal PDF overlay layout (Canva template + stamp coordinates).
    'natal_report' => require __DIR__ . '/natal_report.php',

    // Solar Return PDF overlay layout (Canva template + stamp coordinates).
    'solar_report' => require __DIR__ . '/solar_report.php',

    // Transits PDF overlay layout (Canva template + stamp coordinates).
    'transit_report' => require __DIR__ . '/transit_report.php',

    // Synastry PDF overlay layout (Canva template + stamp coordinates).
    'synastry_report' => require __DIR__ . '/synastry_report.php',

    // Composite PDF overlay layout (Canva template + stamp coordinates).
    'composite_report' => require __DIR__ . '/composite_report.php',
];
