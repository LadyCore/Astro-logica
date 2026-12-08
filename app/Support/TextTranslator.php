<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Lightweight EN→ES translator (MyMemory) with on-disk cache.
 */
final class TextTranslator
{
    private string $cacheDir;

    public function __construct(?string $cacheDir = null)
    {
        $this->cacheDir = $cacheDir ?? (dirname(__DIR__, 2) . '/storage/cache/translations');
    }

    public function translate(string $text, string $from = 'en', string $to = 'es'): string
    {
        $text = trim($text);
        if ($text === '' || $from === $to) {
            return $text;
        }

        $cached = $this->readCache($from, $to, $text);
        if ($cached !== null) {
            return $cached;
        }

        $translated = $this->requestMyMemory($text, $from, $to);
        if ($translated === null || $translated === '' || $this->isNoopEcho($text, $translated, $from, $to)) {
            // MyMemory free tier often 429s; keep Spanish UI alive with a second public engine.
            $translated = $this->requestGoogleGtx($text, $from, $to);
        }
        if ($translated === null || $translated === '') {
            return $text;
        }

        // Don't cache no-op EN→ES echoes (providers sometimes return the English source).
        if (!$this->isNoopEcho($text, $translated, $from, $to)) {
            $this->writeCache($from, $to, $text, $translated);
        }
        return $translated;
    }

    private function isNoopEcho(string $source, string $translated, string $from, string $to): bool
    {
        if ($from === $to) {
            return false;
        }
        if (mb_strlen($source) <= 24) {
            return false;
        }

        return mb_strtolower(trim($translated)) === mb_strtolower(trim($source));
    }

    /**
     * @param list<string> $texts
     * @return list<string>
     */
    public function translateMany(array $texts, string $from = 'en', string $to = 'es'): array
    {
        $out = [];
        foreach ($texts as $text) {
            $out[] = $this->translate((string) $text, $from, $to);
            // Gentle pacing for free tier.
            usleep(80_000);
        }
        return $out;
    }

    private function requestMyMemory(string $text, string $from, string $to): ?string
    {
        // MyMemory soft limit ~500 chars per request for best results; chunk long text.
        if (mb_strlen($text) > 450) {
            $chunks = $this->chunkSentences($text, 420);
            $parts = [];
            foreach ($chunks as $chunk) {
                $part = $this->requestMyMemory($chunk, $from, $to);
                if ($part === null) {
                    return null;
                }
                $parts[] = $part;
                usleep(80_000);
            }
            return trim(implode(' ', $parts));
        }

        $url = 'https://api.mymemory.translated.net/get?' . http_build_query([
            'q' => $text,
            'langpair' => $from . '|' . $to,
        ], '', '&', PHP_QUERY_RFC3986);

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || !is_string($body) || $body === '') {
            return null;
        }

        $json = json_decode($body, true);
        if (!is_array($json)) {
            return null;
        }
        $translated = $json['responseData']['translatedText'] ?? null;
        if (!is_string($translated) || $translated === '') {
            return null;
        }

        // Ignore quota / invalid machine replies that echo the source.
        if (strcasecmp(trim($translated), trim($text)) === 0 && $from !== $to) {
            // Still accept exact matches for proper nouns; only reject obvious failures with ERROR.
        }
        if (str_contains(strtoupper($translated), 'MYMEMORY WARNING') || str_contains(strtoupper($translated), 'QUERY LENGTH LIMIT')) {
            return null;
        }

        return trim(html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Unofficial public Google translate endpoint used as MyMemory fallback.
     * Best-effort only; failures return null so the caller keeps the EN source.
     */
    private function requestGoogleGtx(string $text, string $from, string $to): ?string
    {
        if (mb_strlen($text) > 450) {
            $chunks = $this->chunkSentences($text, 420);
            $parts = [];
            foreach ($chunks as $chunk) {
                $part = $this->requestGoogleGtx($chunk, $from, $to);
                if ($part === null) {
                    return null;
                }
                $parts[] = $part;
                usleep(60_000);
            }
            return trim(implode(' ', $parts));
        }

        $url = 'https://translate.googleapis.com/translate_a/single?' . http_build_query([
            'client' => 'gtx',
            'sl' => $from,
            'tl' => $to,
            'dt' => 't',
            'q' => $text,
        ], '', '&', PHP_QUERY_RFC3986);

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'User-Agent: Astro-logica/1.0 (+horoscope-i18n)',
            ],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || !is_string($body) || $body === '') {
            return null;
        }

        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json[0]) || !is_array($json[0])) {
            return null;
        }

        $parts = [];
        foreach ($json[0] as $row) {
            if (is_array($row) && isset($row[0]) && is_string($row[0]) && $row[0] !== '') {
                $parts[] = $row[0];
            }
        }
        $translated = trim(implode('', $parts));
        if ($translated === '' || $this->isNoopEcho($text, $translated, $from, $to)) {
            return null;
        }

        return $translated;
    }

    /**
     * @return list<string>
     */
    private function chunkSentences(string $text, int $maxLen): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', $text) ?: [$text];
        $chunks = [];
        $buf = '';
        foreach ($parts as $part) {
            $candidate = $buf === '' ? $part : ($buf . ' ' . $part);
            if (mb_strlen($candidate) > $maxLen && $buf !== '') {
                $chunks[] = $buf;
                $buf = $part;
            } else {
                $buf = $candidate;
            }
        }
        if ($buf !== '') {
            $chunks[] = $buf;
        }
        return $chunks === [] ? [$text] : $chunks;
    }

    private function cachePath(string $from, string $to, string $text): string
    {
        return $this->cacheDir . '/' . $from . '_' . $to . '_' . sha1($text) . '.txt';
    }

    private function readCache(string $from, string $to, string $text): ?string
    {
        $path = $this->cachePath($from, $to, $text);
        if (!is_readable($path)) {
            return null;
        }
        $value = file_get_contents($path);
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function writeCache(string $from, string $to, string $text, string $translated): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
        @file_put_contents($this->cachePath($from, $to, $text), $translated);
    }
}
