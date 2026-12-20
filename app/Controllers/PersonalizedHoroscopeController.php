<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\BirthForm;
use App\Support\HoroscopeLocalizer;
use App\Support\HoroscopeQuota;
use App\Support\MercadoPagoClient;

/**
 * Personalized weekly horoscope (birth data) with 1 free calc / device, then paid unlock.
 */
final class PersonalizedHoroscopeController extends Controller
{
    public function index(): void
    {
        $defaults = BirthForm::defaults($this->config);
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $source = $submitted ? $_POST : [];
        $form = $submitted
            ? BirthForm::fromRequest($source, $defaults)
            : $defaults;

        $fingerprint = null;
        if ($submitted) {
            $fp = trim((string) ($source['fingerprint'] ?? ''));
            $fingerprint = $fp !== '' ? $fp : null;
        } elseif (isset($_GET['fp'])) {
            $fp = trim((string) $_GET['fp']);
            $fingerprint = $fp !== '' ? $fp : null;
        }

        $quota = HoroscopeQuota::status($fingerprint);
        $pack = HoroscopeQuota::packPublicConfig($this->config);

        $horoscope = null;
        $error = null;
        $payRequired = false;
        $period = null;
        $days = [];
        $astro = new AstroService($this->config);

        if ($submitted) {
            if (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } elseif ($quota['limited']) {
                $payRequired = true;
                $error = null; // shown as dismissible pay popup, not buried page error
            } else {
                $birth = BirthForm::toBirthPayload($form);
                $raw = $astro->getWeeklyPersonalHoroscope($birth);
                if (!empty($raw['error'])) {
                    $error = is_string($raw['message'] ?? null)
                        ? (string) $raw['message']
                        : $this->t('api.chart_missing');
                } else {
                    $data = $raw['data'] ?? $raw;
                    if (is_array($data)) {
                        $uiLang = $this->lang();
                        // Weekly product copy is Spanish-first; still honor explicit ?lang=en.
                        $localizeLang = $uiLang === 'en' ? 'en' : 'es';
                        $localized = (new HoroscopeLocalizer())->localize($data, $localizeLang);
                        $localized = $this->normalizeLucky($localized);
                        $horoscope = $localized;
                        $period = is_array($localized['period'] ?? null) ? $localized['period'] : null;
                        $personal = is_array($localized['personal'] ?? null) ? $localized['personal'] : [];
                        $days = is_array($personal['days'] ?? null)
                            ? $personal['days']
                            : (is_array($localized['days'] ?? null) ? $localized['days'] : []);
                        $quota = HoroscopeQuota::consume($fingerprint);
                    } else {
                        $error = $this->t('api.chart_missing');
                    }
                }
            }
        }

        $this->view('cartas/horoscopo-personalizado', [
            'title' => $this->t('horoscope.personal.title'),
            'pageClass' => 'page-cartas page-horoscopo page-horoscopo-personal',
            'activeNav' => 'horoscopo',
            'activeCard' => 'horoscope-personal',
            'form' => $form,
            'submitted' => $submitted,
            'horoscope' => $horoscope,
            'period' => $period,
            'days' => $days,
            'error' => $error,
            'payRequired' => $payRequired,
            'quota' => $quota,
            'pack' => $pack,
            'apiReady' => $astro->hasApiKey(),
            'fingerprint' => $fingerprint ?? '',
        ]);
    }

    /**
     * Create Mercado Pago Checkout Pro preference for one personalized unlock.
     * POST /api/horoscope/pack  { fingerprint? }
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
            $body = [];
        }

        $fingerprint = isset($body['fingerprint']) ? (string) $body['fingerprint'] : null;
        $quota = HoroscopeQuota::status($fingerprint);
        $pack = HoroscopeQuota::packPublicConfig($this->config);
        // Products tab may buy an extra calculation before the free one is used.
        $advancePurchase = !empty($body['advance_purchase']);

        if (!$pack['enabled']) {
            $this->json(503, [
                'error' => true,
                'code' => 'pack_not_configured',
                'message' => $this->t('horoscope.personal.pack.not_configured'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
            ]);
            return;
        }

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
                'message' => $this->t('horoscope.personal.pack.not_configured'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
            ]);
            return;
        }

        $baseUrl = $this->publicBaseUrl();
        $nonce = bin2hex(random_bytes(4));
        $externalRef = 'horoscope|' . $quota['device_key'] . '|' . $nonce;
        $unitPrice = (float) $pack['price_ars'];
        $currency = (string) $pack['currency'];
        $resultUrl = $baseUrl . '/pago/resultado';

        $preference = $client->createPreference([
            'title' => 'Astro-lógica · horóscopo personalizado',
            'quantity' => 1,
            'unit_price' => $unitPrice,
            'currency_id' => $currency,
            'external_reference' => $externalRef,
            'notification_url' => $baseUrl . '/api/mercadopago/webhook',
            'back_urls' => [
                'success' => $resultUrl . '?status=success&product=personalized_horoscope',
                'pending' => $resultUrl . '?status=pending&product=personalized_horoscope',
                'failure' => $resultUrl . '?status=failure&product=personalized_horoscope',
            ],
            'metadata' => [
                'product' => HoroscopeQuota::PRODUCT,
                'device_key' => $quota['device_key'],
                'visitor_id' => $quota['visitor_id'],
                'unlock_credits' => 1,
                'price_ars' => $unitPrice,
                'price_usd' => (string) ($pack['price_usd'] ?? '1.25'),
                'rate_source' => (string) ($pack['rate_source'] ?? ''),
            ],
        ]);

        if (!$preference['ok']) {
            $this->json(502, [
                'error' => true,
                'code' => 'mp_preference_failed',
                'message' => $this->t('horoscope.personal.pack.error'),
                'quota' => $this->quotaPayload($quota),
                'pack' => $pack,
            ]);
            return;
        }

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
     * Refresh device quota after payment return.
     * POST /api/horoscope/quota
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
        $quota = HoroscopeQuota::status($fingerprint);

        $this->json(200, [
            'quota' => $this->quotaPayload($quota),
            'limited' => (bool) $quota['limited'],
            'pack' => HoroscopeQuota::packPublicConfig($this->config),
        ]);
    }

    /**
     * @param array<string, mixed> $quota
     * @return array{used:int, remaining:int, limit:int, bonus:int, free:int, device_key:string}
     */
    private function quotaPayload(array $quota): array
    {
        return [
            'used' => (int) ($quota['used'] ?? 0),
            'remaining' => (int) ($quota['remaining'] ?? 0),
            'limit' => (int) ($quota['limit'] ?? HoroscopeQuota::FREE_CALCS),
            'bonus' => (int) ($quota['bonus'] ?? 0),
            'free' => (int) ($quota['free'] ?? HoroscopeQuota::FREE_CALCS),
            'device_key' => (string) ($quota['device_key'] ?? ''),
        ];
    }

    /** @param array<string, mixed> $payload */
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
     * Normalize lucky fields so the shared weekly view can render them.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalizeLucky(array $data): array
    {
        $lucky = is_array($data['lucky'] ?? null) ? $data['lucky'] : [];
        if (isset($lucky['color']) && is_array($lucky['color'])) {
            $lucky['color'] = (string) ($lucky['color']['label'] ?? $lucky['color']['key'] ?? '');
        }
        if (!isset($lucky['time']) || $lucky['time'] === '' || $lucky['time'] === null) {
            $window = $lucky['time_window'] ?? null;
            if (is_array($window)) {
                $lucky['time'] = (string) ($window['display'] ?? (
                    trim((string) ($window['start'] ?? '') . ' - ' . (string) ($window['end'] ?? ''), ' -')
                ));
            }
        }
        $data['lucky'] = $lucky;

        return $data;
    }
}
