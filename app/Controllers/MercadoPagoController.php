<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\ChatPaymentStore;
use App\Support\ChatQuota;
use App\Support\MercadoPagoClient;

/**
 * Mercado Pago Checkout Pro: webhook + return page.
 * Credits packs into the name-scoped paid store (idempotent by payment_id).
 */
final class MercadoPagoController extends Controller
{
    /**
     * IPN / Webhooks endpoint.
     * POST|GET /api/mercadopago/webhook
     */
    public function webhook(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $client = MercadoPagoClient::fromConfig($this->config);
        if ($client === null) {
            http_response_code(503);
            echo json_encode(['ok' => false, 'error' => 'mp_not_configured'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $queryType = strtolower(trim((string) ($_GET['type'] ?? $_GET['topic'] ?? '')));
        $queryId = trim((string) ($_GET['data_id'] ?? $_GET['id'] ?? ''));

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($body)) {
            $body = [];
        }

        $type = strtolower(trim((string) ($body['type'] ?? $body['topic'] ?? $queryType)));
        $dataId = '';
        if (is_array($body['data'] ?? null) && isset($body['data']['id'])) {
            $dataId = trim((string) $body['data']['id']);
        }
        if ($dataId === '') {
            $dataId = trim((string) ($body['id'] ?? $queryId));
        }

        // Always 200 quickly for non-payment topics so MP does not retry forever.
        if ($type !== '' && !in_array($type, ['payment', 'merchant_order'], true)) {
            http_response_code(200);
            echo json_encode(['ok' => true, 'ignored' => $type], JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($dataId === '' && $type === 'merchant_order') {
            http_response_code(200);
            echo json_encode(['ok' => true, 'ignored' => 'merchant_order_no_payment'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($dataId === '') {
            http_response_code(200);
            echo json_encode(['ok' => true, 'ignored' => 'missing_id'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $xSignature = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? '');
        $xRequestId = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
        if (!$client->validateWebhookSignature($xSignature, $xRequestId, $dataId)) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'invalid_signature'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // merchant_order: try to extract payment ids later if needed; prefer type=payment.
        if ($type === 'merchant_order') {
            http_response_code(200);
            echo json_encode(['ok' => true, 'ignored' => 'merchant_order'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $result = $this->creditApprovedPayment($client, $dataId);
        http_response_code(200);
        echo json_encode([
            'ok' => (bool) ($result['ok'] ?? false),
            'credited' => (bool) ($result['credited'] ?? false),
            'status' => (string) ($result['status'] ?? ''),
            'error' => $result['error'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Buyer return from Checkout Pro.
     * GET /pago/resultado?status=success|pending|failure&payment_id=…
     */
    public function result(): void
    {
        $statusParam = strtolower(trim((string) ($_GET['status'] ?? $_GET['collection_status'] ?? '')));
        $paymentId = trim((string) (
            $_GET['payment_id']
            ?? $_GET['collection_id']
            ?? ''
        ));
        if ($paymentId === 'null') {
            $paymentId = '';
        }

        $pack = ChatQuota::packPublicConfig($this->config);
        $creditNote = null;
        $uiStatus = match ($statusParam) {
            'approved', 'success' => 'success',
            'pending', 'in_process' => 'pending',
            'failure', 'rejected', 'cancelled', 'canceled' => 'failure',
            default => ($paymentId !== '' ? 'success' : 'pending'),
        };

        // Best-effort credit on return (idempotent with webhook).
        if ($paymentId !== '' && in_array($uiStatus, ['success', 'pending'], true)) {
            $client = MercadoPagoClient::fromConfig($this->config);
            if ($client !== null) {
                $result = $this->creditApprovedPayment($client, $paymentId);
                if (!empty($result['credited']) || (($result['error'] ?? '') === 'already_credited')) {
                    $uiStatus = 'success';
                    $creditNote = 'credited';
                } elseif (($result['status'] ?? '') === 'pending' || ($result['status'] ?? '') === 'in_process') {
                    $uiStatus = 'pending';
                } elseif (($result['status'] ?? '') !== '' && !in_array((string) $result['status'], ['approved', 'accredited'], true)) {
                    if ($uiStatus === 'success' && empty($result['ok'])) {
                        // Keep success messaging if MP says approved but credit failed oddly — show pending.
                        $uiStatus = 'pending';
                    }
                }
            }
        }

        $titleKey = match ($uiStatus) {
            'success' => 'pago.result.success_title',
            'failure' => 'pago.result.failure_title',
            default => 'pago.result.pending_title',
        };
        $leadKey = match ($uiStatus) {
            'success' => 'pago.result.success_lead',
            'failure' => 'pago.result.failure_lead',
            default => 'pago.result.pending_lead',
        };

        $this->view('pago/resultado', [
            'title' => $this->t($titleKey),
            'pageClass' => 'page-pago-result',
            'activeNav' => '',
            'pagoStatus' => $uiStatus,
            'pagoTitle' => $this->t($titleKey),
            'pagoLead' => $this->t($leadKey, [
                'email' => (string) ($pack['contact_email'] ?? 'astro.logica.uge@gmail.com'),
                'queries' => (string) ((int) ($pack['queries'] ?? 3)),
            ]),
            'pagoHint' => $this->t('pago.result.hint'),
            'pack' => $pack,
            'creditNote' => $creditNote,
        ]);
    }

    /**
     * @return array{ok:bool, credited:bool, status:string, error:?string, person_key:?string}
     */
    private function creditApprovedPayment(MercadoPagoClient $client, string $paymentId): array
    {
        $fetched = $client->getPayment($paymentId);
        if (!$fetched['ok'] || !is_array($fetched['data'])) {
            return [
                'ok' => false,
                'credited' => false,
                'status' => '',
                'error' => $fetched['error'] ?? 'fetch_failed',
                'person_key' => null,
            ];
        }

        $payment = $fetched['data'];
        $mpStatus = strtolower(trim((string) ($payment['status'] ?? '')));
        $personKey = $this->personKeyFromPayment($payment);
        $pack = ChatQuota::packPublicConfig($this->config);
        $queries = (int) ($pack['queries'] ?? 3);

        if (!in_array($mpStatus, ['approved', 'accredited'], true)) {
            return [
                'ok' => true,
                'credited' => false,
                'status' => $mpStatus !== '' ? $mpStatus : 'unknown',
                'error' => null,
                'person_key' => $personKey,
            ];
        }

        if ($personKey === null || $personKey === '' || $personKey === 'anon') {
            return [
                'ok' => false,
                'credited' => false,
                'status' => $mpStatus,
                'error' => 'missing_person_key',
                'person_key' => $personKey,
            ];
        }

        $meta = [
            'source' => 'mercadopago',
            'mp_status' => $mpStatus,
            'preference_id' => (string) ($payment['preference_id'] ?? ''),
            'external_reference' => (string) ($payment['external_reference'] ?? ''),
            'visitor_id' => $this->visitorIdFromPayment($payment),
        ];

        $credit = ChatPaymentStore::creditPayment(
            (string) ($payment['id'] ?? $paymentId),
            $personKey,
            $queries,
            $meta,
        );

        return [
            'ok' => (bool) $credit['ok'],
            'credited' => (bool) $credit['credited'],
            'status' => $mpStatus,
            'error' => $credit['error'],
            'person_key' => $personKey,
        ];
    }

    /**
     * @param array<string, mixed> $payment
     */
    private function personKeyFromPayment(array $payment): ?string
    {
        $meta = is_array($payment['metadata'] ?? null) ? $payment['metadata'] : [];
        $fromMeta = trim((string) ($meta['person_key'] ?? ''));
        if ($fromMeta !== '') {
            return ChatQuota::normalizePersonKey($fromMeta);
        }

        $ref = trim((string) ($payment['external_reference'] ?? ''));
        if ($ref === '') {
            return null;
        }
        // Formats: "pk:euge" or "astro|euge|abc123"
        if (str_starts_with($ref, 'pk:')) {
            return ChatQuota::normalizePersonKey(substr($ref, 3));
        }
        $parts = explode('|', $ref);
        if (count($parts) >= 2 && strtolower($parts[0]) === 'astro') {
            return ChatQuota::normalizePersonKey($parts[1]);
        }

        return ChatQuota::normalizePersonKey($ref);
    }

    /**
     * @param array<string, mixed> $payment
     */
    private function visitorIdFromPayment(array $payment): string
    {
        $meta = is_array($payment['metadata'] ?? null) ? $payment['metadata'] : [];

        return preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($meta['visitor_id'] ?? '')) ?? '';
    }
}
