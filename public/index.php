<?php

declare(strict_types=1);

$config = require dirname(__DIR__) . '/bootstrap/app.php';

// Finish or retry gift handoff mail without spending a new report when a job
// id already exists. Failures stay pending; the page itself still renders.
try {
    \App\Services\NatalGiftDelivery::retryDue($config);
} catch (\Throwable) {
}

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uri = rtrim($uri, '/') ?: '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$routes = [
    'GET /robots.txt' => [\App\Controllers\DiscoverabilityController::class, 'robots'],
    'HEAD /robots.txt' => [\App\Controllers\DiscoverabilityController::class, 'robots'],
    'GET /sitemap.xml' => [\App\Controllers\DiscoverabilityController::class, 'sitemap'],
    'HEAD /sitemap.xml' => [\App\Controllers\DiscoverabilityController::class, 'sitemap'],
    'GET /llms.txt' => [\App\Controllers\DiscoverabilityController::class, 'llms'],
    'HEAD /llms.txt' => [\App\Controllers\DiscoverabilityController::class, 'llms'],

    'GET /' => [\App\Controllers\HomeController::class, 'index'],
    'GET /hoy' => [\App\Controllers\HoyController::class, 'index'],
    'GET /cielo-del-dia' => [\App\Controllers\HoyController::class, 'index'],

    'GET /carta-astral' => [\App\Controllers\NatalController::class, 'index'],
    'POST /carta-astral' => [\App\Controllers\NatalController::class, 'index'],
    'POST /carta-astral/pdf' => [\App\Controllers\NatalController::class, 'pdf'],
    'POST /carta-astral/regalo-email' => [\App\Controllers\NatalGiftController::class, 'claim'],
    'POST /carta-astral/regalo-declinar' => [\App\Controllers\NatalGiftController::class, 'decline'],
    'GET /carta-natal' => [\App\Controllers\NatalController::class, 'index'],
    'POST /carta-natal' => [\App\Controllers\NatalController::class, 'index'],
    'POST /carta-natal/pdf' => [\App\Controllers\NatalController::class, 'pdf'],
    'POST /carta-natal/regalo-email' => [\App\Controllers\NatalGiftController::class, 'claim'],
    'POST /carta-natal/regalo-declinar' => [\App\Controllers\NatalGiftController::class, 'decline'],

    'GET /revolucion-solar' => [\App\Controllers\SolarController::class, 'index'],
    'POST /revolucion-solar' => [\App\Controllers\SolarController::class, 'index'],
    'POST /revolucion-solar/pdf' => [\App\Controllers\SolarController::class, 'pdf'],

    'GET /transitos' => [\App\Controllers\TransitController::class, 'index'],
    'POST /transitos' => [\App\Controllers\TransitController::class, 'index'],
    'POST /transitos/pdf' => [\App\Controllers\TransitController::class, 'pdf'],

    'GET /sinastria' => [\App\Controllers\SynastryController::class, 'index'],
    'POST /sinastria' => [\App\Controllers\SynastryController::class, 'index'],
    'POST /sinastria/pdf' => [\App\Controllers\SynastryController::class, 'pdf'],

    'GET /carta-compuesta' => [\App\Controllers\CompositeController::class, 'index'],
    'POST /carta-compuesta' => [\App\Controllers\CompositeController::class, 'index'],
    'POST /carta-compuesta/pdf' => [\App\Controllers\CompositeController::class, 'pdf'],

    'GET /tu-horoscopo' => [\App\Controllers\HoroscopeController::class, 'index'],
    'POST /tu-horoscopo' => [\App\Controllers\HoroscopeController::class, 'index'],
    'GET /horoscopo-semanal' => [\App\Controllers\HoroscopeController::class, 'index'],
    'POST /horoscopo-semanal' => [\App\Controllers\HoroscopeController::class, 'index'],

    'GET /horoscopo-personalizado' => [\App\Controllers\PersonalizedHoroscopeController::class, 'index'],
    'POST /horoscopo-personalizado' => [\App\Controllers\PersonalizedHoroscopeController::class, 'index'],
    'POST /api/horoscope/pack' => [\App\Controllers\PersonalizedHoroscopeController::class, 'pack'],
    'POST /api/horoscope/quota' => [\App\Controllers\PersonalizedHoroscopeController::class, 'quota'],

    'GET /horoscopo-chino' => [\App\Controllers\ChineseHoroscopeController::class, 'index'],
    'POST /horoscopo-chino' => [\App\Controllers\ChineseHoroscopeController::class, 'index'],

    // Paid products catalog (chat pack + extra personalized horoscope)
    'GET /productos' => [\App\Controllers\ProductsController::class, 'index'],

    // Sobre Astro-lógica (about + public reviews)
    'GET /sobre' => [\App\Controllers\SobreController::class, 'index'],
    'POST /sobre' => [\App\Controllers\SobreController::class, 'index'],
    'GET /sobre-astro-logica' => [\App\Controllers\SobreController::class, 'index'],
    'POST /sobre-astro-logica' => [\App\Controllers\SobreController::class, 'index'],

    // Visitor feedback (bug / suggestion) → email
    'POST /api/feedback' => [\App\Controllers\FeedbackController::class, 'submit'],

    // Hosted AI Chat proxy (key stays server-side)
    'POST /api/chat' => [\App\Controllers\ChatController::class, 'ask'],
    // Mercado Pago pack: create Checkout Pro preference when free queries are exhausted
    'POST /api/chat/pack' => [\App\Controllers\ChatController::class, 'pack'],
    'POST /api/chat/quota' => [\App\Controllers\ChatController::class, 'quota'],
    // Mercado Pago webhook + buyer return page
    'POST /api/mercadopago/webhook' => [\App\Controllers\MercadoPagoController::class, 'webhook'],
    'GET /api/mercadopago/webhook' => [\App\Controllers\MercadoPagoController::class, 'webhook'],
    'GET /pago/resultado' => [\App\Controllers\MercadoPagoController::class, 'result'],
    // Emergency admin unlock (UNLOCK_TOKEN). Legacy /desbloquear redirects here.
    'GET /admin/desbloquear' => [\App\Controllers\UnlockController::class, 'admin'],
    'POST /admin/desbloquear' => [\App\Controllers\UnlockController::class, 'admin'],
    'GET /desbloquear' => [\App\Controllers\UnlockController::class, 'redirectLegacy'],
    'POST /desbloquear' => [\App\Controllers\UnlockController::class, 'redirectLegacy'],
];

$key = $method . ' ' . $uri;

if (!isset($routes[$key])) {
    http_response_code(404);
    $title = 'No encontrado';
    $pageClass = 'page-404';
    $activeNav = '';
    $tagline = $config['tagline'] ?? 'Con los Pies en la Tierra y el Corazón en las Estrellas';
    $appName = $config['name'];
    $content = '<section class="content-panel"><h1>404</h1><p>Esta ruta aún no existe en el firmamento.</p><p><a class="text-link" href="/hoy">Volver al Cielo del día</a></p></section>';
    require dirname(__DIR__) . '/app/Views/layouts/main.php';
    exit;
}

[$class, $action] = $routes[$key];
$controller = new $class($config);
$controller->$action();
