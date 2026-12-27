<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\SiteDiscoverability;

/**
 * Crawl files. Used when the matching static file is not on disk.
 */
final class DiscoverabilityController
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
    ) {
    }

    public function robots(): void
    {
        $this->plain(SiteDiscoverability::robotsTxt(), 'text/plain; charset=UTF-8');
    }

    public function sitemap(): void
    {
        $this->plain(SiteDiscoverability::sitemapXml(), 'application/xml; charset=UTF-8');
    }

    public function llms(): void
    {
        $this->plain(SiteDiscoverability::llmsTxt($this->config), 'text/plain; charset=UTF-8');
    }

    private function plain(string $body, string $type): void
    {
        header('Content-Type: ' . $type);
        echo $body;
    }
}
