<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\ChatPaymentStore;
use App\Support\ChatQuota;
use App\Support\ChatUnlockStore;
use App\Support\I18n;

/**
 * Emergency admin unlock for Euge (Mercado Pago fallback).
 *
 * Primary: GET|POST /admin/desbloquear
 * - Login with UNLOCK_TOKEN (URL ?token=… or password form) → session cookie
 * - Authenticated: paste person name → Activar → +PACK_QUERIES
 * - Legacy: still accepts old bank-transfer redeem codes if present
 * - Always Spanish (ops page for Euge), independent of site EN/ES toggle
 *
 * Legacy: /desbloquear redirects here (query string preserved).
 */
final class UnlockController extends Controller
{
    private const COOKIE = 'astro_pack_admin';

    private const COOKIE_TTL = 60 * 60 * 24 * 90;

    public function redirectLegacy(): void
    {
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        $target = '/admin/desbloquear' . ($qs !== '' ? '?' . $qs : '');
        // 307 keeps POST body when old bookmarks still hit /desbloquear.
        $code = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? 307 : 302;
        header('Location: ' . $target, true, $code);
        exit;
    }

    public function admin(): void
    {
        // Ops UI is always Spanish — ignore astro_lang=en cookie / ?lang=en.
        $this->i18n = new I18n('es');

        $expected = trim((string) ($this->config['chat_pack']['unlock_token'] ?? ''));
        $pack = ChatQuota::packPublicConfig($this->config);
        $baseUrl = $this->publicBaseUrl();
        $queries = (int) ($pack['queries'] ?? 3);

        if ($expected === '') {
            $this->renderAdmin([
                'authed' => false,
                'status' => 'error',
                'message' => $this->t('admin.unlock.not_configured'),
                'detail' => null,
                'bookmarkUrl' => '',
                'pack' => $pack,
            ], 503);
            return;
        }

        // Accept token from URL or login form; establish cookie session.
        $incomingToken = $this->incomingToken();
        if ($incomingToken !== '' && hash_equals($expected, $incomingToken)) {
            $this->setAuthCookie($expected);
        }

        $authed = $this->isAuthed($expected) || (
            $incomingToken !== '' && hash_equals($expected, $incomingToken)
        );

        if (!$authed) {
            $badAttempt = $incomingToken !== '' || $this->isLoginPost();
            $this->renderAdmin([
                'authed' => false,
                'status' => $badAttempt ? 'error' : 'login',
                'message' => $badAttempt
                    ? $this->t('admin.unlock.bad_token')
                    : $this->t('admin.unlock.login_lead'),
                'detail' => null,
                'bookmarkUrl' => '',
                'pack' => $pack,
            ], $badAttempt ? 403 : 200);
            return;
        }

        $bookmarkUrl = $baseUrl . '/admin/desbloquear?token=' . rawurlencode($expected);
        $personInput = trim($this->requestPerson());
        $legacyCode = ChatUnlockStore::normalizeCode($this->requestCodigo());
        $status = 'ready';
        $message = $this->t('admin.unlock.ready_lead', ['queries' => (string) $queries]);
        $detail = null;
        $http = 200;

        $isActivate = $this->isActivatePost() || (
            ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
            && ($personInput !== '' || $legacyCode !== '')
        );

        if ($isActivate) {
            if ($personInput === '' && $legacyCode === '') {
                $status = 'error';
                $message = $this->t('admin.unlock.missing_person');
                $http = 422;
            } elseif ($legacyCode !== '' && $personInput === '') {
                // Legacy bank-transfer redeem code path (emergency for old pending codes).
                $result = ChatUnlockStore::markPaid($legacyCode);
                if (!$result['ok'] && ($result['error'] ?? '') === 'not_found') {
                    $status = 'error';
                    $message = $this->t('admin.unlock.not_found', ['code' => $legacyCode]);
                    $http = 404;
                } elseif (($result['error'] ?? '') === 'already_paid') {
                    $status = 'ok';
                    $record = $result['record'] ?? [];
                    $detail = $record;
                    $message = $this->t('admin.unlock.already', [
                        'code' => $legacyCode,
                        'queries' => (string) ((int) ($record['pack_queries'] ?? $queries)),
                        'person' => (string) ($record['person_key'] ?? 'anon'),
                    ]);
                } elseif (!$result['ok']) {
                    $status = 'error';
                    $message = $this->t('admin.unlock.failed');
                    $http = 400;
                } else {
                    $status = 'ok';
                    $record = $result['record'] ?? [];
                    $detail = $record;
                    $message = $this->t('admin.unlock.success', [
                        'code' => $legacyCode,
                        'queries' => (string) ((int) ($record['pack_queries'] ?? $queries)),
                        'person' => (string) ($record['person_key'] ?? 'anon'),
                    ]);
                }
            } else {
                $result = ChatPaymentStore::adminCredit($personInput, $queries);
                if (!$result['ok']) {
                    $status = 'error';
                    $message = ($result['error'] ?? '') === 'missing_person'
                        ? $this->t('admin.unlock.missing_person')
                        : $this->t('admin.unlock.failed');
                    $http = 422;
                } else {
                    $status = 'ok';
                    $record = $result['record'] ?? [];
                    $detail = $record;
                    $message = $this->t('admin.unlock.success_person', [
                        'queries' => (string) ((int) ($record['pack_queries'] ?? $queries)),
                        'person' => (string) ($record['person_key'] ?? ChatQuota::normalizePersonKey($personInput)),
                    ]);
                }
            }
        }

        $this->renderAdmin([
            'authed' => true,
            'status' => $status,
            'message' => $message,
            'detail' => $detail,
            'bookmarkUrl' => $bookmarkUrl,
            'pack' => $pack,
        ], $http);
    }

    /**
     * @param array{
     *   authed:bool,
     *   status:string,
     *   message:string,
     *   detail:?array<string, mixed>,
     *   bookmarkUrl:string,
     *   pack:array<string, mixed>
     * } $data
     */
    private function renderAdmin(array $data, int $http): void
    {
        $this->view('admin/desbloquear', [
            'title' => $this->t('admin.unlock.title'),
            'pageClass' => 'page-admin-unlock',
            'activeNav' => '',
            'adminAuthed' => $data['authed'],
            'adminStatus' => $data['status'],
            'adminMessage' => $data['message'],
            'adminDetail' => $data['detail'],
            'adminBookmarkUrl' => $data['bookmarkUrl'],
            'pack' => $data['pack'],
        ], $http);
    }

    private function incomingToken(): string
    {
        if ($this->isLoginPost()) {
            return trim((string) ($_POST['token'] ?? $_POST['password'] ?? ''));
        }
        return trim((string) ($_GET['token'] ?? ''));
    }

    private function requestPerson(): string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return (string) ($_POST['persona'] ?? $_POST['person'] ?? $_POST['name'] ?? '');
        }
        return (string) ($_GET['persona'] ?? $_GET['person'] ?? $_GET['name'] ?? '');
    }

    private function requestCodigo(): string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return (string) ($_POST['codigo'] ?? $_POST['code'] ?? '');
        }
        return (string) ($_GET['codigo'] ?? $_GET['code'] ?? '');
    }

    private function isLoginPost(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'login') {
            return true;
        }
        $hasSecret = trim((string) ($_POST['token'] ?? $_POST['password'] ?? '')) !== '';
        $hasPerson = trim((string) ($_POST['persona'] ?? $_POST['person'] ?? $_POST['name'] ?? '')) !== '';
        $hasCode = trim((string) ($_POST['codigo'] ?? $_POST['code'] ?? '')) !== '';
        return $hasSecret && !$hasPerson && !$hasCode && $action !== 'activate';
    }

    private function isActivatePost(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }
        $action = (string) ($_POST['action'] ?? 'activate');
        if ($action === 'activate') {
            return true;
        }
        $hasPerson = trim((string) ($_POST['persona'] ?? $_POST['person'] ?? $_POST['name'] ?? '')) !== '';
        $hasCode = trim((string) ($_POST['codigo'] ?? $_POST['code'] ?? '')) !== '';
        return $hasPerson || $hasCode;
    }

    private function isAuthed(string $expectedToken): bool
    {
        $cookie = isset($_COOKIE[self::COOKIE]) ? (string) $_COOKIE[self::COOKIE] : '';
        if ($cookie === '') {
            return false;
        }
        return hash_equals($this->authCookieValue($expectedToken), $cookie);
    }

    private function setAuthCookie(string $expectedToken): void
    {
        $value = $this->authCookieValue($expectedToken);
        $_COOKIE[self::COOKIE] = $value;
        if (!headers_sent()) {
            setcookie(self::COOKIE, $value, [
                'expires' => time() + self::COOKIE_TTL,
                'path' => '/',
                'secure' => $this->requestIsHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    private function authCookieValue(string $expectedToken): string
    {
        return hash_hmac('sha256', 'astro-pack-admin-v1', $expectedToken);
    }

    private function publicBaseUrl(): string
    {
        $https = $this->requestIsHttps();
        $host = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '' && !str_contains($host, "\n") && !str_contains($host, "\r")) {
            return ($https ? 'https' : 'http') . '://' . $host;
        }
        return rtrim((string) ($this->config['url'] ?? ''), '/');
    }

    private function requestIsHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }
}
