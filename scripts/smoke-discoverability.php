#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: public crawl files and Spanish page identity.
 *
 * Usage:
 *   php scripts/smoke-discoverability.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap/app.php';

use App\Support\SiteDiscoverability;

$config = require $root . '/config/app.php';
$failures = [];

$assert = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) {
        $failures[] = $message;
    }
};

$robots = SiteDiscoverability::robotsTxt();
$sitemap = SiteDiscoverability::sitemapXml();
$llms = SiteDiscoverability::llmsTxt($config);
$json = json_encode(SiteDiscoverability::jsonLd($config), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$assert(str_contains($robots, "User-agent: *\nAllow: /"), 'robots allows crawling');
$assert(str_contains($robots, 'Sitemap: https://astro-logica.online/sitemap.xml'), 'robots declares sitemap');
$assert(!str_contains($robots, 'Disallow: /hoy'), 'robots does not block public pages');

$assert(is_string($json) && $json !== '', 'json-ld encodes');
$assert(is_string($json) && str_contains($json, '"@type":"WebSite"'), 'json-ld has WebSite');
$assert(is_string($json) && str_contains($json, '"@type":"Organization"'), 'json-ld has Organization');
$assert(is_string($json) && str_contains($json, 'Astro-lógica'), 'json-ld names Astro-lógica');
$assert(is_string($json) && str_contains($json, 'astro.logica.uge@gmail.com'), 'json-ld has public contact email');
$assert(is_string($json) && str_contains($json, 'https://linktr.ee/astrologica.witch'), 'json-ld includes linked Linktree');
$assert(is_string($json) && str_contains($json, 'https://open.spotify.com/show/15wEyrB3EtGu9RKdWaVQ0M'), 'json-ld includes linked Spotify show');
$assert(is_string($json) && !str_contains(strtolower($json), 'pinterest'), 'json-ld omits hidden Pinterest');
$assert(is_string($json) && !str_contains($json, 'aggregateRating'), 'json-ld does not invent ratings');
$assert(is_string($json) && !str_contains($json, '"Offer"'), 'json-ld does not invent offers');
$assert(is_string($json) && !str_contains($json, 'price'), 'json-ld does not invent prices');

$assert(str_contains($llms, 'Astro-lógica'), 'llms names the site');
$assert(str_contains($llms, 'español'), 'llms is in Spanish');
$assert(str_contains($llms, 'astro.logica.uge@gmail.com'), 'llms has contact email');
$assert(!str_contains(strtolower($llms), 'pinterest'), 'llms omits hidden Pinterest');
$assert(!str_contains(strtolower($llms), 'mcp'), 'llms does not add MCP');

foreach (SiteDiscoverability::pages() as $page) {
    $url = SiteDiscoverability::absoluteUrl($page['path']);
    $assert(str_contains($sitemap, '<loc>' . $url . '</loc>'), 'sitemap lists ' . $page['path']);
    $assert(str_contains($llms, $url), 'llms lists ' . $page['path']);
    $assert($page['title'] !== '', 'title for ' . $page['path']);
    $assert($page['description'] !== '', 'description for ' . $page['path']);
    $assert((bool) preg_match('/[áéíóúñÁÉÍÓÚÑ¿¡]|Astro-lógica|Carta|Cielo|Horóscopo|Sobre|Productos|Tránsitos|Sinastría|Revolución/u', $page['title'] . $page['description']), 'Spanish copy for ' . $page['path']);
}

$assert(!str_contains($sitemap, '/admin/'), 'sitemap omits admin');
$assert(!str_contains($sitemap, '/pago/'), 'sitemap omits payment return');
$assert(!str_contains($sitemap, '/api/'), 'sitemap omits API');
$assert(!str_contains($sitemap, '/carta-natal'), 'sitemap omits natal alias');
$assert(!str_contains($sitemap, '/cielo-del-dia'), 'sitemap omits hoy alias');

$alias = SiteDiscoverability::pageForPath('/carta-natal');
$assert(is_array($alias) && $alias['path'] === '/carta-astral', 'carta-natal canonical is carta-astral');
$hoyAlias = SiteDiscoverability::pageForPath('/cielo-del-dia');
$assert(is_array($hoyAlias) && $hoyAlias['path'] === '/hoy', 'cielo-del-dia canonical is hoy');

$staticRobots = (string) file_get_contents($root . '/public/robots.txt');
$staticSitemap = (string) file_get_contents($root . '/public/sitemap.xml');
$staticLlms = (string) file_get_contents($root . '/public/llms.txt');
$assert($staticRobots === $robots, 'public/robots.txt matches catalog');
$assert($staticSitemap === $sitemap, 'public/sitemap.xml matches catalog');
$assert($staticLlms === $llms, 'public/llms.txt matches catalog');

if ($failures !== []) {
    fwrite(STDERR, "smoke-discoverability failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "smoke-discoverability ok\n";
