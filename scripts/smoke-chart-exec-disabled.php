#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smoke: chart pages and ChartSvgEmbedder must not fatal when exec is disabled.
 *
 * Hostinger shared hosting puts exec/shell_exec/passthru/proc_open/system in
 * disable_functions. ChartSvgEmbedder lives in namespace App\Support, so an
 * unqualified exec() looks for App\Support\exec() and 500s every chart GET.
 *
 * Usage:
 *   php scripts/smoke-chart-exec-disabled.php
 *
 * The default run re-invokes this file with shell functions disabled.
 * Direct simulation:
 *   php -d disable_functions=exec,shell_exec,passthru,system,proc_open,popen \
 *     scripts/smoke-chart-exec-disabled.php --disabled
 */

$root = dirname(__DIR__);
$disabledFlag = in_array('--disabled', $argv, true);
$shellDisabled = !function_exists('exec');

if (!$disabledFlag && !$shellDisabled) {
    $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
    $disable = 'exec,shell_exec,passthru,system,proc_open,popen,pcntl_exec';
    $cmd = escapeshellarg($php)
        . ' -d disable_functions=' . escapeshellarg($disable)
        . ' ' . escapeshellarg(__FILE__)
        . ' --disabled';
    passthru($cmd, $code);
    if ($code !== 0) {
        exit($code);
    }

    echo "--- baseline (shell available) ---\n";
    require $root . '/bootstrap/app.php';
    $ready = App\Support\ChartSvgEmbedder::environmentReady();
    $diag = App\Support\ChartSvgEmbedder::diagnose();
    if (!is_bool($ready)) {
        fwrite(STDERR, "FAIL  environmentReady() did not return bool with shell available\n");
        exit(1);
    }
    echo 'PASS  environmentReady() with shell available: ' . ($ready ? 'true' : 'false') . "\n";
    echo 'PASS  shellAvailable() with shell available: ' . (App\Support\ChartSvgEmbedder::shellAvailable() ? 'true' : 'false') . "\n";
    if (empty($diag['shell'])) {
        fwrite(STDERR, "FAIL  diagnose() reported shell unavailable while exec exists\n");
        exit(1);
    }
    echo "PASS  diagnose() reports shell available\n";
    exit(0);
}

$fail = 0;
$assert = static function (bool $ok, string $label) use (&$fail): void {
    if ($ok) {
        echo "PASS  {$label}\n";
        return;
    }
    echo "FAIL  {$label}\n";
    $fail++;
};

require $root . '/bootstrap/app.php';

use App\Controllers\CompositeController;
use App\Controllers\NatalController;
use App\Controllers\SolarController;
use App\Controllers\SynastryController;
use App\Controllers\TransitController;
use App\Support\ChartSvgEmbedder;

$config = require $root . '/config/app.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
$_POST = [];

$controllers = [
    'carta-astral' => [NatalController::class, 'Carta Astral', 'Datos de nacimiento'],
    'revolucion-solar' => [SolarController::class, 'Revolución Solar', 'Datos de nacimiento'],
    'transitos' => [TransitController::class, 'Tránsitos', 'Natal + momento'],
    'sinastria' => [SynastryController::class, 'Sinastría', 'Datos de ambas personas'],
    'carta-compuesta' => [CompositeController::class, 'Carta compuesta', 'Datos de ambas personas'],
];

$rendered = [];
foreach ($controllers as $route => [$class, $title, $formTitle]) {
    $threw = false;
    $html = '';
    $error = '';
    try {
        ob_start();
        $controller = new $class($config);
        $controller->index();
        $html = (string) ob_get_clean();
    } catch (Throwable $e) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        $threw = true;
        $error = $e::class . ': ' . $e->getMessage();
    }
    $rendered[$route] = [
        'class' => $class,
        'title' => $title,
        'formTitle' => $formTitle,
        'threw' => $threw,
        'html' => $html,
        'error' => $error,
    ];
}

echo "--- exec disabled simulation ---\n";
$assert(!function_exists('exec'), 'exec is unavailable in this process');
$assert(!function_exists('shell_exec'), 'shell_exec is unavailable in this process');
$assert(!function_exists('passthru'), 'passthru is unavailable in this process');
$assert(!function_exists('proc_open'), 'proc_open is unavailable in this process');
$assert(!function_exists('system'), 'system is unavailable in this process');
$assert(ChartSvgEmbedder::shellAvailable() === false, 'shellAvailable() is false when exec is disabled');

$ready = null;
$readyThrew = false;
try {
    $ready = ChartSvgEmbedder::environmentReady();
} catch (Throwable $e) {
    $readyThrew = true;
    echo 'FAIL  environmentReady() threw: ' . $e->getMessage() . "\n";
    $fail++;
}
$assert(!$readyThrew && is_bool($ready), 'environmentReady() returns bool without throwing');

$diag = null;
$diagThrew = false;
try {
    $diag = ChartSvgEmbedder::diagnose();
} catch (Throwable $e) {
    $diagThrew = true;
    echo 'FAIL  diagnose() threw: ' . $e->getMessage() . "\n";
    $fail++;
}
$assert(!$diagThrew && is_array($diag), 'diagnose() returns array without throwing');
if (is_array($diag)) {
    $assert(($diag['shell'] ?? true) === false, 'diagnose() reports shell unavailable');
    $assert(($diag['pymupdf'] ?? true) === false, 'diagnose() does not claim pymupdf without exec');
    $assert(($diag['rsvg_convert'] ?? true) === false, 'diagnose() does not claim rsvg-convert without exec');
}

$assert(
    ChartSvgEmbedder::hasRasterBackend() === (
        extension_loaded('imagick') && class_exists(Imagick::class)
    ),
    'hasRasterBackend() ignores shell rasterizers when exec is disabled'
);

$scanRoots = [
    $root . '/app',
    $root . '/scripts',
    $root . '/bootstrap',
    $root . '/public',
    $root . '/config',
];
$unsafe = [];
foreach ($scanRoots as $scanRoot) {
    if (!is_dir($scanRoot)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scanRoot, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        $src = file_get_contents($path);
        if (!is_string($src) || !preg_match('/^\s*namespace\s+/m', $src)) {
            continue;
        }
        $codeOnly = preg_replace('!/\*.*?\*/!s', '', $src) ?? $src;
        $codeOnly = preg_replace('/^\s*\/\/.*$/m', '', $codeOnly) ?? $codeOnly;
        $codeOnly = preg_replace('/^\s*#.*$/m', '', $codeOnly) ?? $codeOnly;
        if (preg_match_all('/(?<!\\\\)\b(exec|shell_exec|passthru|proc_open|system|popen|escapeshellarg|escapeshellcmd)\s*\(/', $codeOnly, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                $unsafe[] = $path . ' :: ' . $match[0];
            }
        }
    }
}
$assert($unsafe === [], 'namespaced PHP files do not call shell builtins without a leading backslash');
foreach ($unsafe as $hit) {
    echo "      {$hit}\n";
}

foreach ($rendered as $route => $page) {
    if ($page['threw']) {
        echo 'FAIL  ' . $page['class'] . '::index() threw: ' . $page['error'] . "\n";
        $fail++;
    }
    $assert(!$page['threw'], $page['class'] . '::index() does not throw with exec disabled');
    $assert($page['html'] !== '', $route . ' GET rendered HTML');
    $assert(str_contains($page['html'], $page['title']), $route . ' HTML contains page title');
    $assert(str_contains($page['html'], $page['formTitle']), $route . ' HTML contains the chart form');
    $assert(!str_contains($page['html'], 'App\\Support\\exec'), $route . ' HTML does not leak the exec fatal');
    if (is_bool($ready) && $ready === false) {
        $assert(
            str_contains($page['html'], 'Por ahora no se puede descargar el PDF'),
            $route . ' shows the Spanish PDF fallback when embed backend is missing'
        );
    }
}

exit($fail > 0 ? 1 : 0);
