<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Shared SVG → PDF chart embedding for natal / solar / transit reports.
 *
 * Prefer raster PNG (pymupdf / rsvg / Imagick); fall back to TCPDF ImageSVG
 * after normalizing fill/stroke "None" which trips TCPDF spot-color lookup.
 *
 * Runtime requirements (at least one path must work):
 *   - php-xml (`xml_parser_create`) for TCPDF ImageSVG fallback, AND/OR
 *   - `rsvg-convert` (librsvg), AND/OR
 *   - Python `pymupdf`, AND/OR
 *   - PHP Imagick with SVG support
 *
 * Without any of these, chart SVGs cannot be stamped and stamp() throws.
 */
final class ChartSvgEmbedder
{
    /** @var list<string> */
    private array $tempFiles = [];

    public function __construct(private readonly string $tempDir)
    {
        if (!is_dir($this->tempDir)) {
            @mkdir($this->tempDir, 0775, true);
        }
    }

    /**
     * True when at least one SVG→PDF backend is available on this host.
     */
    public static function environmentReady(): bool
    {
        return self::hasRasterBackend() || self::hasImageSvgBackend();
    }

    public static function hasImageSvgBackend(): bool
    {
        return function_exists('xml_parser_create');
    }

    public static function hasRasterBackend(): bool
    {
        return self::pymupdfAvailable()
            || self::commandExists('rsvg-convert')
            || (extension_loaded('imagick') && class_exists(\Imagick::class));
    }

    /**
     * Machine-readable capability probe for doctor scripts / UI hints.
     *
     * @return array{
     *   ready: bool,
     *   php_xml: bool,
     *   rsvg_convert: bool,
     *   pymupdf: bool,
     *   imagick: bool,
     *   missing: list<string>
     * }
     */
    public static function diagnose(): array
    {
        $phpXml = self::hasImageSvgBackend();
        $rsvg = self::commandExists('rsvg-convert');
        $pymupdf = self::pymupdfAvailable();
        $imagick = extension_loaded('imagick') && class_exists(\Imagick::class);
        $ready = $phpXml || $rsvg || $pymupdf || $imagick;

        $missing = [];
        if (!$phpXml) {
            $missing[] = 'php-xml (xml_parser_create) — required for TCPDF ImageSVG fallback';
        }
        if (!$rsvg && !$pymupdf && !$imagick) {
            $missing[] = 'rasterizer: install librsvg2-bin (rsvg-convert) and/or pip install pymupdf and/or php-imagick';
        }

        return [
            'ready' => $ready,
            'php_xml' => $phpXml,
            'rsvg_convert' => $rsvg,
            'pymupdf' => $pymupdf,
            'imagick' => $imagick,
            'missing' => $missing,
        ];
    }

    public static function missingDepsMessage(string $locale = 'es'): string
    {
        if ($locale === 'en') {
            return 'PDF chart embedding needs php-xml (xml_parser_create) and/or a rasterizer '
                . '(rsvg-convert, pymupdf, or Imagick). Run: php scripts/doctor-pdf.php';
        }

        return 'Para incrustar el gráfico en el PDF hace falta php-xml (xml_parser_create) '
            . 'y/o un rasterizador (rsvg-convert, pymupdf o Imagick). Ejecutá: php scripts/doctor-pdf.php';
    }

    /**
     * @return bool true when a chart graphic was stamped
     *
     * @throws RuntimeException when SVG is present but the host has no embed backend
     */
    public function stamp(Fpdi $pdf, string $svg, float $x, float $y, float $w, float $h): bool
    {
        $svg = trim($svg);
        if ($svg === '' || !str_contains($svg, '<svg')) {
            return false;
        }

        if (!self::environmentReady()) {
            throw new RuntimeException(self::missingDepsMessage('es'));
        }

        $normalized = $this->normalizeSvg($svg);
        $png = $this->rasterizeToPng($normalized);
        if ($png !== null) {
            $pdf->Image($png, $x, $y, $w, $h, 'PNG', '', '', false, 300, '', false, false, 0, false, false, true);
            return true;
        }

        if (!self::hasImageSvgBackend()) {
            // Rasterizers reported available but all failed; ImageSVG also unavailable.
            throw new RuntimeException(self::missingDepsMessage('es'));
        }

        $path = $this->writeTempSvg($normalized);
        try {
            $pdf->ImageSVG($path, $x, $y, $w, $h, '', '', '', 0, true);
            return true;
        } catch (\Throwable $e) {
            throw new RuntimeException(
                self::missingDepsMessage('es') . ' (' . $e->getMessage() . ')',
                0,
                $e
            );
        }
    }

    public function cleanup(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];
    }

    private function normalizeSvg(string $svg): string
    {
        // TCPDF spot-color table uses lowercase "none"; FreeAstro / some SVGs emit "None".
        $svg = preg_replace('/\b(fill|stroke)\s*=\s*"None"/i', '$1="none"', $svg) ?? $svg;
        $svg = preg_replace("/\b(fill|stroke)\s*=\s*'None'/i", "$1='none'", $svg) ?? $svg;
        $svg = str_replace(['fill:None', 'stroke:None', 'fill: None', 'stroke: None'], ['fill:none', 'stroke:none', 'fill:none', 'stroke:none'], $svg);
        return $svg;
    }

    private function rasterizeToPng(string $svg): ?string
    {
        $svgPath = $this->writeTempSvg($svg);
        $pngPath = preg_replace('/\.svg$/i', '.png', $svgPath) ?: ($svgPath . '.png');

        if ($this->rasterizeWithPymupdf($svgPath, $pngPath)) {
            $this->tempFiles[] = $pngPath;
            return $pngPath;
        }
        if ($this->rasterizeWithRsvg($svgPath, $pngPath)) {
            $this->tempFiles[] = $pngPath;
            return $pngPath;
        }
        if ($this->rasterizeWithImagick($svgPath, $pngPath)) {
            $this->tempFiles[] = $pngPath;
            return $pngPath;
        }

        return null;
    }

    private function rasterizeWithPymupdf(string $svgPath, string $pngPath): bool
    {
        $script = <<<'PY'
import sys
try:
    import pymupdf
except ImportError:
    sys.exit(2)
doc = pymupdf.open(sys.argv[1])
page = doc[0]
pix = page.get_pixmap(matrix=pymupdf.Matrix(2, 2), alpha=False)
pix.save(sys.argv[2])
PY;
        $cmd = 'python3 -c ' . escapeshellarg($script) . ' ' . escapeshellarg($svgPath) . ' ' . escapeshellarg($pngPath) . ' 2>/dev/null';
        exec($cmd, $out, $code);
        return $code === 0 && is_readable($pngPath) && filesize($pngPath) > 0;
    }

    private function rasterizeWithRsvg(string $svgPath, string $pngPath): bool
    {
        if (!self::commandExists('rsvg-convert')) {
            return false;
        }
        $cmd = 'rsvg-convert -w 1400 -h 1400 ' . escapeshellarg($svgPath) . ' -o ' . escapeshellarg($pngPath) . ' 2>/dev/null';
        exec($cmd, $out, $code);
        return $code === 0 && is_readable($pngPath) && filesize($pngPath) > 0;
    }

    private function rasterizeWithImagick(string $svgPath, string $pngPath): bool
    {
        if (!extension_loaded('imagick') || !class_exists(\Imagick::class)) {
            return false;
        }
        try {
            $img = new \Imagick();
            $img->setResolution(144, 144);
            $img->readImage($svgPath);
            $img->setImageFormat('png');
            $img->writeImage($pngPath);
            $img->clear();
            $img->destroy();
            return is_readable($pngPath) && filesize($pngPath) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function pymupdfAvailable(): bool
    {
        $cmd = 'python3 -c ' . escapeshellarg('import pymupdf') . ' 2>/dev/null';
        exec($cmd, $out, $code);
        return $code === 0;
    }

    private static function commandExists(string $name): bool
    {
        $cmd = 'command -v ' . escapeshellarg($name) . ' 2>/dev/null';
        exec($cmd, $out, $code);
        return $code === 0 && isset($out[0]) && $out[0] !== '';
    }

    private function writeTempSvg(string $svg): string
    {
        $path = rtrim($this->tempDir, '/') . '/chart-embed-' . bin2hex(random_bytes(8)) . '.svg';
        if (!str_starts_with($svg, '<?xml')) {
            $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg;
        }
        if (file_put_contents($path, $svg) === false) {
            throw new RuntimeException('No se pudo preparar el SVG de la carta para el PDF.');
        }
        $this->tempFiles[] = $path;
        return $path;
    }
}
