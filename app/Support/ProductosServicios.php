<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Later catalog for reading combos, Pinterest, and a tarot outbound link.
 * Hidden while the feature flag is off. Empty URLs are not invented.
 */
final class ProductosServicios
{
    /** @param array<string, mixed> $config */
    public static function enabled(array $config): bool
    {
        $block = $config['productos_servicios'] ?? [];
        return is_array($block) && !empty($block['enabled']);
    }

    public static function publicUrl(mixed $raw): ?string
    {
        $url = trim((string) $raw);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        return $url;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array{title: string, lead: string}>
     */
    public static function readingCombos(array $config): array
    {
        $raw = $config['productos_servicios']['reading_combos'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $out[] = [
                'title' => $title,
                'lead' => trim((string) ($item['lead'] ?? '')),
            ];
        }

        return $out;
    }
}
