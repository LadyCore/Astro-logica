<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Public outbound URLs for the Productos dropdown.
 * Linktree is visible. Pinterest stays prepared in config and hidden from the public site.
 * Empty URLs are not invented.
 */
final class ProductosServicios
{
    public static function publicUrl(mixed $raw): ?string
    {
        $url = trim((string) $raw);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        // Drop share-tracking query strings and fragments from outbound links.
        return $scheme . '://' . $host . $path;
    }

    /** @param array<string, mixed> $config */
    public static function linktreeUrl(array $config): ?string
    {
        return self::publicUrl($config['productos_menu']['linktree_url'] ?? '');
    }

    /**
     * Prepared Pinterest profile URL. Callers must not render it on the public site
     * until Euge asks to show it in the Productos dropdown.
     *
     * @param array<string, mixed> $config
     */
    public static function hiddenPinterestUrl(array $config): ?string
    {
        return self::publicUrl($config['productos_menu']['pinterest_url'] ?? '');
    }
}
