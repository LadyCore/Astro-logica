<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\ChatQuota;
use App\Support\ChatUnlockStore;

/**
 * Secret unlock URL for Euge: GET /desbloquear?token=…&codigo=…
 * Marks a redeem code as paid so that person gets +PACK_QUERIES chat uses.
 */
final class UnlockController extends Controller
{
    public function unlock(): void
    {
        $expected = trim((string) ($this->config['chat_pack']['unlock_token'] ?? ''));
        $token = trim((string) ($_GET['token'] ?? ''));
        $codigo = ChatUnlockStore::normalizeCode((string) ($_GET['codigo'] ?? $_GET['code'] ?? ''));

        $pack = ChatQuota::packPublicConfig($this->config);
        $status = 'error';
        $http = 400;
        $title = $this->t('unlock.title');
        $message = '';
        $detail = null;

        if ($expected === '') {
            $http = 503;
            $message = $this->t('unlock.not_configured');
        } elseif ($token === '' || !hash_equals($expected, $token)) {
            $http = 403;
            $message = $this->t('unlock.bad_token');
        } elseif ($codigo === '') {
            $http = 422;
            $message = $this->t('unlock.missing_code');
        } else {
            $result = ChatUnlockStore::markPaid($codigo);
            if (!$result['ok'] && ($result['error'] ?? '') === 'not_found') {
                $http = 404;
                $message = $this->t('unlock.not_found', ['code' => $codigo]);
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
            'pack' => $pack,
        ], $http);
    }
}
