#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * PDF chart embedding environment check.
 *
 * Exit 0 when the host can stamp FreeAstroAPI chart SVGs into natal/solar/transit PDFs.
 * Exit 1 when required backends are missing (common tunnel/VM footgun: no php-xml).
 *
 * Usage: php scripts/doctor-pdf.php
 */

$root = dirname(__DIR__);
$autoload = $root . '/vendor/autoload.php';
if (is_readable($autoload)) {
    require $autoload;
} else {
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'App\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
        $path = $root . '/app/' . $relative . '.php';
        if (is_readable($path)) {
            require $path;
        }
    });
}

use App\Support\ChartSvgEmbedder;

$diag = ChartSvgEmbedder::diagnose();

$yes = static fn (bool $ok): string => $ok ? 'OK' : 'MISSING';

echo "Astro-lógica PDF chart embed doctor\n";
echo str_repeat('-', 40) . "\n";
echo 'php-xml (xml_parser_create): ' . $yes($diag['php_xml']) . "\n";
echo 'shell exec:                  ' . $yes(!empty($diag['shell'])) . "\n";
echo 'rsvg-convert (librsvg):      ' . $yes($diag['rsvg_convert']) . "\n";
echo 'pymupdf (python3):           ' . $yes($diag['pymupdf']) . "\n";
echo 'php Imagick:                 ' . $yes($diag['imagick']) . "\n";
echo str_repeat('-', 40) . "\n";

$cache = $root . '/storage/cache';
$cacheOk = is_dir($cache) ? is_writable($cache) : @mkdir($cache, 0775, true);
echo 'storage/cache writable:      ' . $yes((bool) $cacheOk) . "\n";

$templates = [
    'reporte-cn.pdf' => $root . '/storage/templates/reporte-cn.pdf',
    'revolucion-solar.pdf' => $root . '/storage/templates/revolucion-solar.pdf',
    'transitos.pdf' => $root . '/storage/templates/transitos.pdf',
    'sinastria.pdf' => $root . '/storage/templates/sinastria.pdf',
    'carta-compuesta.pdf' => $root . '/storage/templates/carta-compuesta.pdf',
];
foreach ($templates as $label => $path) {
    echo 'template ' . $label . ': ' . $yes(is_readable($path)) . "\n";
}

echo str_repeat('-', 40) . "\n";

if ($diag['ready'] && $cacheOk) {
    echo "READY — chart SVGs can be embedded into PDF reports.\n";
    echo "Preferred install for new VMs:\n";
    echo "  sudo apt-get install -y php-xml librsvg2-bin\n";
    echo "  pip install pymupdf   # optional, sharper raster\n";
    exit(0);
}

echo "NOT READY — PDF downloads will fail loudly instead of shipping a blank chart.\n";
foreach ($diag['missing'] as $item) {
    echo '  - ' . $item . "\n";
}
if (!$cacheOk) {
    echo "  - storage/cache is not writable\n";
}
echo "\nFix (Debian/Ubuntu):\n";
echo "  sudo apt-get install -y php-xml librsvg2-bin\n";
echo "  # then restart php / the tunnel process\n";
echo "  pip install pymupdf   # optional\n";
exit(1);
