<?php

declare(strict_types=1);

namespace App\Support;

use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Shared SVG → PDF chart embedding for natal / solar / transit reports.
 *
 * Prefer raster PNG (pymupdf / rsvg / Imagick); fall back to TCPDF ImageSVG
 * after normalizing fill/stroke "None" which trips TCPDF spot-color lookup.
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
     * @return bool true when a chart graphic was stamped
     */
    public function stamp(Fpdi $pdf, string $svg, float $x, float $y, float $w, float $h): bool
    {
        $svg = trim($svg);
        if ($svg === '' || !str_contains($svg, '<svg')) {
            return false;
        }

        $normalized = $this->normalizeSvg($svg);
        $png = $this->rasterizeToPng($normalized);
        if ($png !== null) {
            $pdf->Image($png, $x, $y, $w, $h, 'PNG', '', '', false, 300, '', false, false, 0, false, false, true);
            return true;
        }

        if (!function_exists('xml_parser_create')) {
            return false;
        }

        $path = $this->writeTempSvg($normalized);
        try {
            $pdf->ImageSVG($path, $x, $y, $w, $h, '', '', '', 0, true);
            return true;
        } catch (\Throwable) {
            return false;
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
        if (!$this->commandExists('rsvg-convert')) {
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

    private function commandExists(string $name): bool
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
            throw new \RuntimeException('No se pudo preparar el SVG de la carta para el PDF.');
        }
        $this->tempFiles[] = $path;
        return $path;
    }
}
