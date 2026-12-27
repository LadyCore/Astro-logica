<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\PsychologicalReportPdfBranding;

/**
 * FreeAstroAPI natal psychological report client.
 *
 * Starts an async English report from stored birth data and polls
 * GET /api/v1/natal/report/{job_id}. A completed job PDF is downloaded
 * with GET format=pdf and does not spend another report credit.
 * Callers must not use start() in preview or dry-run mode: a fresh
 * report spends a report credit.
 */
final class NatalReportClient
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
    ) {
    }

    /**
     * @param array<string, mixed> $birth
     * @return array{ok:bool, job_id:?string, status:?string, markdown:?string, error:?string}
     */
    public function start(array $birth, string $idempotencyKey): array
    {
        $apiKey = $this->apiKey();
        if ($apiKey === '') {
            return $this->fail('missing_api_key');
        }

        $payload = $this->payload($birth);
        $response = $this->request(
            'POST',
            $this->natalPath(),
            $payload,
            $idempotencyKey,
        );
        if (!$response['ok']) {
            return $this->fail($response['error'] ?? 'report_start_failed');
        }

        return $this->fromBody($response['body']);
    }

    /**
     * Remaining FreeAstroAPI natal report credits.
     * GET only — does not start a report and does not spend a credit.
     * A failed check returns null so callers can treat it as no credit.
     */
    public function remainingReportCredits(): ?int
    {
        if ($this->apiKey() === '') {
            return null;
        }

        $response = $this->request('GET', $this->creditsPath(), null, null);
        if (!$response['ok']) {
            return null;
        }

        $raw = $response['body']['report_credits_remaining'] ?? null;
        if (is_int($raw)) {
            return max(0, $raw);
        }
        if (is_numeric($raw)) {
            return max(0, (int) $raw);
        }

        return null;
    }

    /**
     * @return array{ok:bool, job_id:?string, status:?string, markdown:?string, error:?string}
     */
    public function poll(string $jobId): array
    {
        $apiKey = $this->apiKey();
        if ($apiKey === '') {
            return $this->fail('missing_api_key');
        }
        $jobId = trim($jobId);
        if ($jobId === '') {
            return $this->fail('missing_job');
        }

        $path = rtrim($this->reportPath(), '/') . '/' . rawurlencode($jobId);
        $response = $this->request('GET', $path . '?format=json', null, null);
        if (!$response['ok']) {
            return $this->fail($response['error'] ?? 'report_poll_failed');
        }

        $parsed = $this->fromBody($response['body']);
        if ($parsed['job_id'] === null) {
            $parsed['job_id'] = $jobId;
        }
        return $parsed;
    }

    /**
     * Download the FreeAstroAPI PDF for a completed job, including the natal wheel.
     * GET only. Does not start a report and does not spend a credit.
     *
     * @return array{ok:bool, pdf:?string, error:?string}
     */
    public function downloadPdf(string $jobId): array
    {
        if ($this->apiKey() === '') {
            return ['ok' => false, 'pdf' => null, 'error' => 'missing_api_key'];
        }
        $jobId = trim($jobId);
        if ($jobId === '') {
            return ['ok' => false, 'pdf' => null, 'error' => 'missing_job'];
        }

        $url = PsychologicalReportPdfBranding::pdfDownloadUrl($this->baseUrl(), $jobId, $this->config);
        $response = $this->requestPdf($url);
        if (!$response['ok']) {
            return ['ok' => false, 'pdf' => null, 'error' => $response['error']];
        }
        $pdf = $response['body'];
        if (!is_string($pdf) || !str_starts_with($pdf, '%PDF')) {
            return ['ok' => false, 'pdf' => null, 'error' => 'pdf_not_ready'];
        }

        return ['ok' => true, 'pdf' => $pdf, 'error' => null];
    }

    /**
     * @param array<string, mixed> $birth
     * @return array<string, mixed>
     */
    public function payload(array $birth): array
    {
        $body = [
            'name' => (string) ($birth['name'] ?? 'Subject'),
            'year' => (int) ($birth['year'] ?? 0),
            'month' => (int) ($birth['month'] ?? 0),
            'day' => (int) ($birth['day'] ?? 0),
            'hour' => (int) ($birth['hour'] ?? 12),
            'minute' => (int) ($birth['minute'] ?? 0),
            'time_known' => !empty($birth['time_known']),
            'city' => (string) ($birth['city'] ?? ''),
            'tz_str' => (string) ($birth['tz_str'] ?? 'AUTO'),
            'psychological_report' => PsychologicalReportPdfBranding::applyToRequest([
                'enabled' => true,
                'mode' => 'async',
                'style' => 'standard',
                'language' => 'en',
                'markdown' => true,
                'output_format' => 'pdf',
                'include_chart_in_pdf' => true,
            ], $this->config),
        ];
        if (isset($birth['lat'], $birth['lng'])) {
            $body['lat'] = (float) $birth['lat'];
            $body['lng'] = (float) $birth['lng'];
        }

        return $body;
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{ok:bool, body:array<string, mixed>, error:?string}
     */
    private function request(string $method, string $path, ?array $payload, ?string $idempotencyKey): array
    {
        $url = str_starts_with($path, 'http') ? $path : $this->baseUrl() . $path;
        $headers = [
            'Accept: application/json',
            'x-api-key: ' . $this->apiKey(),
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'body' => [], 'error' => 'curl_init'];
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ];
        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'body' => [], 'error' => $curlError !== '' ? $curlError : 'empty_response'];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'body' => [], 'error' => 'invalid_json'];
        }
        if ($code < 200 || $code >= 300) {
            $message = is_string($decoded['message'] ?? null) ? $decoded['message'] : 'http_' . $code;
            return ['ok' => false, 'body' => $decoded, 'error' => $message];
        }

        return ['ok' => true, 'body' => $decoded, 'error' => null];
    }

    /**
     * @return array{ok:bool, body:string, error:?string}
     */
    private function requestPdf(string $url): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'body' => '', 'error' => 'curl_init'];
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => [
                'Accept: application/pdf',
                'x-api-key: ' . $this->apiKey(),
            ],
            CURLOPT_TIMEOUT => 60,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'body' => '', 'error' => $curlError !== '' ? $curlError : 'empty_response'];
        }
        if ($code < 200 || $code >= 300) {
            $decoded = json_decode($raw, true);
            $message = is_array($decoded) && is_string($decoded['message'] ?? null)
                ? $decoded['message']
                : 'http_' . $code;
            return ['ok' => false, 'body' => '', 'error' => $message];
        }

        return ['ok' => true, 'body' => $raw, 'error' => null];
    }

    /**
     * @param array<string, mixed> $body
     * @return array{ok:bool, job_id:?string, status:?string, markdown:?string, error:?string}
     */
    private function fromBody(array $body): array
    {
        $report = is_array($body['psychological_report'] ?? null) ? $body['psychological_report'] : $body;
        $jobId = isset($report['job_id']) && is_string($report['job_id']) ? $report['job_id'] : null;
        $status = isset($report['status']) && is_string($report['status']) ? $report['status'] : null;
        $markdown = null;
        if (isset($report['report_markdown']) && is_string($report['report_markdown'])) {
            $markdown = $report['report_markdown'];
        } elseif (isset($body['report_markdown']) && is_string($body['report_markdown'])) {
            $markdown = $body['report_markdown'];
        } elseif (isset($report['report_content']) && is_string($report['report_content'])) {
            $markdown = $report['report_content'];
        }

        if ($status === 'failed') {
            return [
                'ok' => false,
                'job_id' => $jobId,
                'status' => $status,
                'markdown' => null,
                'error' => 'report_failed',
            ];
        }

        if ($markdown !== null && trim($markdown) !== '') {
            return [
                'ok' => true,
                'job_id' => $jobId,
                'status' => $status ?? 'completed',
                'markdown' => $markdown,
                'error' => null,
            ];
        }

        if ($jobId !== null) {
            return [
                'ok' => true,
                'job_id' => $jobId,
                'status' => $status ?? 'pending',
                'markdown' => null,
                'error' => null,
            ];
        }

        return $this->fail('report_response_incomplete');
    }

    /**
     * @return array{ok:bool, job_id:?string, status:?string, markdown:?string, error:?string}
     */
    private function fail(string $error): array
    {
        return [
            'ok' => false,
            'job_id' => null,
            'status' => null,
            'markdown' => null,
            'error' => $error,
        ];
    }

    private function apiKey(): string
    {
        $api = is_array($this->config['astro_api'] ?? null) ? $this->config['astro_api'] : [];
        return is_string($api['api_key'] ?? null) ? (string) $api['api_key'] : '';
    }

    private function baseUrl(): string
    {
        $api = is_array($this->config['astro_api'] ?? null) ? $this->config['astro_api'] : [];
        return rtrim((string) ($api['base_url'] ?? 'https://api.freeastroapi.com'), '/');
    }

    private function natalPath(): string
    {
        $api = is_array($this->config['astro_api'] ?? null) ? $this->config['astro_api'] : [];
        return (string) ($api['natal_path'] ?? '/api/v1/natal/calculate');
    }

    private function reportPath(): string
    {
        $report = is_array($this->config['psychological_report'] ?? null) ? $this->config['psychological_report'] : [];
        $path = (string) ($report['report_path'] ?? '/api/v1/natal/report');
        return $path !== '' ? $path : '/api/v1/natal/report';
    }

    private function creditsPath(): string
    {
        $report = is_array($this->config['psychological_report'] ?? null) ? $this->config['psychological_report'] : [];
        $path = (string) ($report['credits_path'] ?? '/api/v1/natal/report-credits');
        return $path !== '' ? $path : '/api/v1/natal/report-credits';
    }
}
