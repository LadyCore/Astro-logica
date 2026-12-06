<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\ChatQuota;
use App\Support\ChatUnlockStore;

/**
 * Secret unlock URL for Euge:
 * - GET /desbloquear?token=…&codigo=… → mark paid
 * - GET /desbloquear?token=… (no codigo) → paste-code form (bookmark once)
 * - POST /desbloquear with token + codigo → same as GET unlock
 */
final class UnlockController extends Controller
{
    public function unlock(): void
    {
        $expected = trim((string) ($this->config['chat_pack']['unlock_token'] ?? ''));
        $token = $this->requestToken();
        $codigo = ChatUnlockStore::normalizeCode($this->requestCodigo());

        $pack = ChatQuota::packPublicConfig($this->config);
        $appUrl = $this->publicBaseUrl();
        $bookmarkUrl = $this->bookmarkUrl($appUrl, $token);

        $status = 'error';
        $http = 400;
        $title = $this->t('unlock.title');
        $message = '';
        $detail = null;
        $showForm = false;

        if ($expected === '') {
            $http = 503;
            $message = $this->t('unlock.not_configured');
        } elseif ($token === '' || !hash_equals($expected, $token)) {
            $http = 403;
            $message = $this->t('unlock.bad_token');
        } elseif ($codigo === '') {
            // Valid token, no code yet → ops form (safe to bookmark with token only).
            $http = 200;
            $status = 'form';
            $showForm = true;
            $message = $this->t('unlock.form_lead');
        } else {
            $result = ChatUnlockStore::markPaid($codigo);
            if (!$result['ok'] && ($result['error'] ?? '') === 'not_found') {
                $http = 404;
                $message = $this->t('unlock.not_found', ['code' => $codigo]);
                // Still show the form so Euge can retry without retyping the token.
                $showForm = true;
                $status = 'form';
            } elseif (($result['error'] ?? '') === 'already_paid') {
                $http = 200;
                $status = 'ok';
                $record = $result['record'] ?? [];
                $queries = (int) ($record['pack_queries'] ?? $pack['queries']);
                $person = (string) ($record['person_key'] ?? '');
                $message = $this->t('unlock.already', [
                    'code' => $codigo,
                    'queries' => (string) $queries,
                    'person' => $person !== '' ? $person : 'anon',
                ]);
                $detail = $record;
            } elseif (!$result['ok']) {
                $http = 400;
                $message = $this->t('unlock.failed');
                $showForm = true;
                $status = 'form';
            } else {
                $http = 200;
                $status = 'ok';
                $record = $result['record'] ?? [];
                $queries = (int) ($record['pack_queries'] ?? $pack['queries']);
                $person = (string) ($record['person_key'] ?? '');
                $message = $this->t('unlock.success', [
                    'code' => $codigo,
                    'queries' => (string) $queries,
                    'person' => $person !== '' ? $person : 'anon',
                ]);
                $detail = $record;
            }
        }

        $this->view('unlock/result', [
            'title' => $title,
            'pageClass' => 'page-unlock',
            'activeNav' => '',
            'unlockStatus' => $status,
            'unlockMessage' => $message,
            'unlockDetail' => $detail,
            'unlockShowForm' => $showForm,
            'unlockToken' => $showForm ? $token : '',
            'unlockBookmarkUrl' => ($status === 'ok' || $showForm) ? $bookmarkUrl : '',
            'unlockFullExample' => ($status === 'ok' && $codigo !== '')
                ? $this->fullUnlockUrl($appUrl, $token, $codigo)
                : '',
            'pack' => $pack,
        ], $http);
    }

    private function requestToken(): string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return trim((string) ($_POST['token'] ?? ''));
        }
        return trim((string) ($_GET['token'] ?? ''));
    }

    private function requestCodigo(): string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return (string) ($_POST['codigo'] ?? $_POST['code'] ?? '');
        }
        return (string) ($_GET['codigo'] ?? $_GET['code'] ?? '');
    }

    private function bookmarkUrl(string $appUrl, string $token): string
    {
        if ($token === '') {
            return '';
        }
        $base = $appUrl !== '' ? $appUrl : '';
        return $base . '/desbloquear?token=' . rawurlencode($token);
    }

    private function fullUnlockUrl(string $appUrl, string $token, string $codigo): string
    {
        return $this->bookmarkUrl($appUrl, $token) . '&codigo=' . rawurlencode($codigo);
    }

    /**
     * Prefer the live request host (tunnel / Hostinger) over APP_URL when available.
     */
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
}
