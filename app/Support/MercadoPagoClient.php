<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Minimal Mercado Pago Checkout Pro client (Preference + Payment APIs via cURL).
 * No Composer SDK — Hostinger-friendly plain PHP.
 */
final class MercadoPagoClient
{
    private const API_BASE = 'https://api.mercadopago.com';

    public function __construct(
        private readonly string $accessToken,
        private readonly string $webhookSecret = '',
    ) {
    }

    public static function fromConfig(array $config): ?self
    {
        $pack = is_array($config['chat_pack'] ?? null) ? $config['chat_pack'] : [];
        $token = trim((string) ($pack['mp_access_token'] ?? ''));
        if ($token === '') {
            return null;
        }
        $secret = trim((string) ($pack['mp_webhook_secret'] ?? ''));

        return new self($token, $secret);
    }

    public function isConfigured(): bool
    {
        return $this->accessToken !== '';
    }

    /**
     * @param array{
     *   title:string,
     *   quantity:int,
     *   unit_price:float,
     *   currency_id:string,
     *   external_reference:string,
     *   notification_url:string,
     *   back_urls:array{success:string,pending:string,failure:string},
     *   payer_email?:string,
     *   metadata?:array<string, scalar|null>
     * } $payload
     * @return array{ok:bool, preference_id:?string, init_point:?string, sandbox_init_point:?string, raw:?array<string, mixed>, error:?string}
     */
    public function createPreference(array $payload): array
    {
        $body = [
            'items' => [[
                'title' => (string) $payload['title'],
                'quantity' => max(1, (int) $payload['quantity']),
                'unit_price' => round((float) $payload['unit_price'], 2),
                'currency_id' => strtoupper((string) $payload['currency_id']),
            ]],
            'external_reference' => (string) $payload['external_reference'],
            'notification_url' => (string) $payload['notification_url'],
            'back_urls' => [
                'success' => (string) $payload['back_urls']['success'],
                'pending' => (string) $payload['back_urls']['pending'],
                'failure' => (string) $payload['back_urls']['failure'],
            ],
            'auto_return' => 'approved',
            'statement_descriptor' => 'ASTRO-LOGICA',
        ];

        if (!empty($payload['metadata']) && is_array($payload['metadata'])) {
            $body['metadata'] = $payload['metadata'];
        }

        $result = $this->request('POST', '/checkout/preferences', $body);
        if (!$result['ok']) {
            return [
                'ok' => false,
                'preference_id' => null,
                'init_point' => null,
                'sandbox_init_point' => null,
                'raw' => $result['data'],
                'error' => $result['error'] ?? 'preference_failed',
            ];
        }

        $data = $result['data'] ?? [];
        $init = is_string($data['init_point'] ?? null) ? (string) $data['init_point'] : null;
        $sandbox = is_string($data['sandbox_init_point'] ?? null)
            ? (string) $data['sandbox_init_point']
            : null;

        return [
            'ok' => true,
            'preference_id' => is_string($data['id'] ?? null) ? (string) $data['id'] : null,
            'init_point' => $init,
            'sandbox_init_point' => $sandbox,
            'raw' => $data,
            'error' => null,
        ];
    }

    /**
     * @return array{ok:bool, data:?array<string, mixed>, error:?string}
     */
    public function getPayment(string $paymentId): array
    {
        $paymentId = preg_replace('/[^0-9a-zA-Z_-]/', '', $paymentId) ?? '';
        if ($paymentId === '') {
            return ['ok' => false, 'data' => null, 'error' => 'missing_payment_id'];
        }

        return $this->request('GET', '/v1/payments/' . rawurlencode($paymentId));
    }

    /**
     * Validate x-signature when MP_WEBHOOK_SECRET is set.
     * If secret is empty, returns true (validation skipped).
     *
     * @see https://www.mercadopago.com.ar/developers/es/docs/your-integrations/notifications/webhooks
     */
    public function validateWebhookSignature(
        string $xSignature,
        string $xRequestId,
        string $dataId,
    ): bool {
        if ($this->webhookSecret === '') {
            return true;
        }
        if ($xSignature === '' || $dataId === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $xSignature) as $chunk) {
            $kv = explode('=', trim($chunk), 2);
            if (count($kv) === 2) {
                $parts[trim($kv[0])] = trim($kv[1]);
            }
        }
        $ts = $parts['ts'] ?? '';
        $hash = $parts['v1'] ?? '';
        if ($ts === '' || $hash === '') {
            return false;
        }

        $manifest = "id:{$dataId};request-id:{$xRequestId};ts:{$ts};";
        $expected = hash_hmac('sha256', $manifest, $this->webhookSecret);

        return hash_equals($expected, $hash);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{ok:bool, data:?array<string, mixed>, error:?string, http_code:int}
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = self::API_BASE . $path;
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'data' => null, 'error' => 'curl_init_failed', 'http_code' => 0];
        }

        $headers = [
            'Authorization: Bearer ' . $this->accessToken,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || !is_string($raw)) {
            return ['ok' => false, 'data' => null, 'error' => 'curl_error_' . $errno, 'http_code' => $http];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }

        if ($http < 200 || $http >= 300) {
            $msg = is_string($data['message'] ?? null)
                ? (string) $data['message']
                : ('http_' . $http);

            return ['ok' => false, 'data' => $data, 'error' => $msg, 'http_code' => $http];
        }

        return ['ok' => true, 'data' => $data, 'error' => null, 'http_code' => $http];
    }
}
