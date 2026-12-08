<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\ReviewStore;

final class SobreController extends Controller
{
    public function index(): void
    {
        $flash = null;
        $flashKind = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $stars = (int) ($_POST['stars'] ?? 0);
            $text = (string) ($_POST['text'] ?? '');
            $name = (string) ($_POST['name'] ?? '');
            $ip = $this->clientIp();
            $result = ReviewStore::add($stars, $text, $name, $ip);

            if ($result['ok']) {
                // PRG so refresh does not re-post.
                header('Location: /sobre?ok=1', true, 303);
                exit;
            }

            $flashKind = 'error';
            $flash = match ($result['error'] ?? '') {
                'empty' => $this->t('sobre.review.error_empty'),
                'too_long' => $this->t('sobre.review.error_long'),
                'throttle' => $this->t('sobre.review.error_throttle'),
                default => $this->t('sobre.review.error'),
            };
        }

        if (isset($_GET['ok']) && (string) $_GET['ok'] === '1' && $flash === null) {
            $flashKind = 'ok';
            $flash = $this->t('sobre.review.thanks');
        }

        $this->view('sobre/index', [
            'title' => $this->t('nav.sobre'),
            'pageClass' => 'page-sobre',
            'activeNav' => 'sobre',
            'reviews' => ReviewStore::all(),
            'flash' => $flash,
            'flashKind' => $flashKind,
            'maxText' => ReviewStore::MAX_TEXT,
            'maxName' => ReviewStore::MAX_NAME,
        ]);
    }

    private function clientIp(): ?string
    {
        $candidates = [
            (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        ];
        foreach ($candidates as $raw) {
            if ($raw === '') {
                continue;
            }
            // X-Forwarded-For may be a list — take the first.
            $parts = array_map('trim', explode(',', $raw));
            foreach ($parts as $part) {
                if (filter_var($part, FILTER_VALIDATE_IP)) {
                    return $part;
                }
            }
        }

        return null;
    }
}
