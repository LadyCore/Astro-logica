<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Public crawl files and page identity for finding Astro-lógica.
 * Facts come from pages and links already on the site. No invented reviews,
 * prices, or hidden profiles.
 */
final class SiteDiscoverability
{
    public const ORIGIN = 'https://astro-logica.online';

    public const EMAIL = 'astro.logica.uge@gmail.com';

    public const TAGLINE = 'Con los Pies en la Tierra y el Corazón en las Estrellas';

    /**
     * Canonical public pages. Aliases stay out of the sitemap.
     *
     * @return list<array{path:string,title:string,description:string,llms:string}>
     */
    public static function pages(): array
    {
        return [
            [
                'path' => '/',
                'title' => 'Astro-lógica — Con los Pies en la Tierra y el Corazón en las Estrellas',
                'description' => 'Astro-lógica: habitá tus fases con claridad. Luna, tránsitos y tu carta natal como brújula íntima, con los pies en la tierra y el corazón en las estrellas.',
                'llms' => 'Inicio del sitio: cielo del día, temporada zodiacal, horóscopo chino y acceso a las cartas.',
            ],
            [
                'path' => '/hoy',
                'title' => 'Cielo del día · Astro-lógica',
                'description' => 'Cielo del día de Astro-lógica: fase lunar, posiciones planetarias e interpretación de la astrología de hoy.',
                'llms' => 'Fase lunar, posiciones planetarias e interpretación del cielo de hoy.',
            ],
            [
                'path' => '/carta-astral',
                'title' => 'Carta astral · Astro-lógica',
                'description' => 'Carta astral de Astro-lógica: tu mapa natal calculado a partir de fecha, hora y lugar de nacimiento.',
                'llms' => 'Cálculo de la carta natal con fecha, hora y lugar de nacimiento.',
            ],
            [
                'path' => '/revolucion-solar',
                'title' => 'Revolución solar · Astro-lógica',
                'description' => 'Revolución solar de Astro-lógica: la carta del año, el instante en que el Sol vuelve a tu longitud natal.',
                'llms' => 'Carta del año: el cielo del cumpleaños, cuando el Sol vuelve a tu longitud natal.',
            ],
            [
                'path' => '/transitos',
                'title' => 'Tránsitos · Astro-lógica',
                'description' => 'Tránsitos de Astro-lógica: el cielo de ahora sobre tu carta natal, con aspectos activos y bi-rueda.',
                'llms' => 'El cielo de ahora sobre tu carta natal, con aspectos activos y bi-rueda.',
            ],
            [
                'path' => '/sinastria',
                'title' => 'Sinastría · Astro-lógica',
                'description' => 'Sinastría de Astro-lógica: cruza dos cartas natales para leer la dinámica y el potencial del vínculo.',
                'llms' => 'Cruce de dos cartas natales para leer la dinámica del vínculo.',
            ],
            [
                'path' => '/carta-compuesta',
                'title' => 'Carta compuesta · Astro-lógica',
                'description' => 'Carta compuesta de Astro-lógica: la tercera carta del vínculo, armada con los puntos medios de dos nacimientos.',
                'llms' => 'La tercera carta del vínculo, armada con los puntos medios de dos nacimientos.',
            ],
            [
                'path' => '/horoscopo-semanal',
                'title' => 'Horóscopo semanal · Astro-lógica',
                'description' => 'Horóscopo semanal de Astro-lógica: el pulso de tu signo para la semana, en amor, trabajo, dinero y salud.',
                'llms' => 'Horóscopo de la semana según el signo solar.',
            ],
            [
                'path' => '/horoscopo-personalizado',
                'title' => 'Horóscopo personalizado · Astro-lógica',
                'description' => 'Horóscopo personalizado de Astro-lógica: una lectura semanal armada con tus datos de nacimiento.',
                'llms' => 'Lectura semanal armada con fecha, hora y lugar de nacimiento.',
            ],
            [
                'path' => '/horoscopo-chino',
                'title' => 'Horóscopo chino · Astro-lógica',
                'description' => 'Horóscopo chino de Astro-lógica: tu animal y elemento según el calendario lunisolar.',
                'llms' => 'Animal y elemento según el calendario lunisolar y la fecha de nacimiento.',
            ],
            [
                'path' => '/productos',
                'title' => 'Productos · Astro-lógica',
                'description' => 'Productos de Astro-lógica: packs de consultas del chat de la carta y un cálculo extra de horóscopo personalizado. Contacto: astro.logica.uge@gmail.com.',
                'llms' => 'Packs pagos del chat de la carta y del horóscopo personalizado. El contacto de soporte es astro.logica.uge@gmail.com.',
            ],
            [
                'path' => '/sobre',
                'title' => 'Sobre Astro-lógica',
                'description' => 'Sobre Astro-lógica: Euge, astróloga, presenta el proyecto. Contacto: astro.logica.uge@gmail.com.',
                'llms' => 'Quién es Euge y cómo nació el proyecto. Las reseñas públicas se publican en esta página.',
            ],
        ];
    }

    /**
     * Alternate public paths that render the same page as a canonical path.
     *
     * @return array<string, string>
     */
    public static function aliases(): array
    {
        return [
            '/cielo-del-dia' => '/hoy',
            '/carta-natal' => '/carta-astral',
            '/tu-horoscopo' => '/horoscopo-semanal',
            '/sobre-astro-logica' => '/sobre',
        ];
    }

    public static function requestPath(?string $uri = null): string
    {
        $path = parse_url($uri ?? ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $path = rtrim($path, '/') ?: '/';

        return $path;
    }

    /**
     * @return array{path:string,title:string,description:string,llms:string}|null
     */
    public static function pageForPath(string $path): ?array
    {
        $canonical = self::aliases()[$path] ?? $path;
        foreach (self::pages() as $page) {
            if ($page['path'] === $canonical) {
                return $page;
            }
        }

        return null;
    }

    public static function absoluteUrl(string $path): string
    {
        if ($path === '/') {
            return self::ORIGIN . '/';
        }

        return self::ORIGIN . $path;
    }

    public static function robotsTxt(): string
    {
        return <<<TXT
User-agent: *
Allow: /
Disallow: /admin/
Disallow: /desbloquear
Disallow: /api/
Disallow: /pago/

Sitemap: https://astro-logica.online/sitemap.xml

TXT;
    }

    public static function sitemapXml(): string
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];
        foreach (self::pages() as $page) {
            $loc = htmlspecialchars(self::absoluteUrl($page['path']), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lines[] = '  <url>';
            $lines[] = '    <loc>' . $loc . '</loc>';
            $lines[] = '  </url>';
        }
        $lines[] = '</urlset>';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /** @param array<string, mixed> $config */
    public static function llmsTxt(array $config = []): string
    {
        $linktree = ProductosServicios::linktreeUrl($config);
        $spotify = ProductosServicios::publicUrl($config['season_podcast']['show_url'] ?? 'https://open.spotify.com/show/15wEyrB3EtGu9RKdWaVQ0M');

        $lines = [
            '# Astro-lógica',
            '',
            '> ' . self::TAGLINE,
            '',
            'Astro-lógica es el sitio de astrología de Euge (Uge). Ahí podés ver el cielo del día, calcular tu carta natal, tu revolución solar, tus tránsitos, la sinastría y la carta compuesta, y leer el horóscopo semanal, el personalizado y el chino.',
            '',
            'Sitio: ' . self::ORIGIN . '/',
            'Sobre el proyecto: ' . self::absoluteUrl('/sobre'),
            'Contacto: ' . self::EMAIL,
        ];
        if ($linktree !== null) {
            $lines[] = 'Linktree: ' . $linktree;
        }
        if ($spotify !== null) {
            $lines[] = 'Podcast en Spotify: ' . $spotify;
        }
        $lines[] = '';
        $lines[] = '## Páginas públicas';
        $lines[] = '';
        foreach (self::pages() as $page) {
            $lines[] = '- [' . self::llmsLabel($page) . '](' . self::absoluteUrl($page['path']) . '): ' . $page['llms'];
        }
        $lines[] = '';
        $lines[] = '## Notas';
        $lines[] = '';
        $lines[] = '- El idioma principal del sitio es el español.';
        $lines[] = '- `/cielo-del-dia`, `/carta-natal`, `/tu-horoscopo` y `/sobre-astro-logica` son las mismas páginas que `/hoy`, `/carta-astral`, `/horoscopo-semanal` y `/sobre`.';
        $lines[] = '- El mapa para buscadores está en ' . self::ORIGIN . '/sitemap.xml.';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * JSON-LD for the website and for Astro-lógica.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function jsonLd(array $config = []): array
    {
        $sameAs = [];
        $linktree = ProductosServicios::linktreeUrl($config);
        if ($linktree !== null) {
            $sameAs[] = $linktree;
        }
        $spotify = ProductosServicios::publicUrl($config['season_podcast']['show_url'] ?? '');
        if ($spotify !== null) {
            $sameAs[] = $spotify;
        }

        $organization = [
            '@type' => 'Organization',
            '@id' => self::ORIGIN . '/#organization',
            'name' => 'Astro-lógica',
            'url' => self::ORIGIN . '/',
            'email' => self::EMAIL,
            'description' => 'Sitio de astrología de Euge. ' . self::TAGLINE . '.',
            'logo' => self::ORIGIN . '/assets/img/euge-portrait.jpg',
            'founder' => [
                '@type' => 'Person',
                'name' => 'Euge',
                'alternateName' => 'Uge',
                'jobTitle' => 'Astróloga',
                'url' => self::absoluteUrl('/sobre'),
                'image' => self::ORIGIN . '/assets/img/euge-portrait.jpg',
            ],
        ];
        if ($sameAs !== []) {
            $organization['sameAs'] = $sameAs;
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    '@id' => self::ORIGIN . '/#website',
                    'name' => 'Astro-lógica',
                    'url' => self::ORIGIN . '/',
                    'inLanguage' => 'es',
                    'description' => self::pageForPath('/')['description'] ?? self::TAGLINE,
                    'publisher' => ['@id' => self::ORIGIN . '/#organization'],
                ],
                $organization,
            ],
        ];
    }

    /** @param array{path:string,title:string,description:string,llms:string} $page */
    private static function llmsLabel(array $page): string
    {
        return match ($page['path']) {
            '/' => 'Inicio',
            '/hoy' => 'Cielo del día',
            '/carta-astral' => 'Carta astral',
            '/revolucion-solar' => 'Revolución solar',
            '/transitos' => 'Tránsitos',
            '/sinastria' => 'Sinastría',
            '/carta-compuesta' => 'Carta compuesta',
            '/horoscopo-semanal' => 'Horóscopo semanal',
            '/horoscopo-personalizado' => 'Horóscopo personalizado',
            '/horoscopo-chino' => 'Horóscopo chino',
            '/productos' => 'Productos',
            '/sobre' => 'Sobre Astro-lógica',
            default => $page['title'],
        };
    }
}
