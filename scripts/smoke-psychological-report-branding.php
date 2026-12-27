<?php

declare(strict_types=1);

/**
 * Fixture smoke: natal psychological_report PDF branding stays Astro-lógica
 * with the FreeAstroAPI profile logo off. Does not call the API.
 *
 * Usage: php scripts/smoke-psychological-report-branding.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap/app.php';

use App\Support\PsychologicalReportPdfBranding;

$fail = 0;
$assert = static function (bool $ok, string $label) use (&$fail): void {
    if ($ok) {
        echo "PASS  {$label}\n";
        return;
    }
    echo "FAIL  {$label}\n";
    $fail++;
};

$config = require $root . '/config/app.php';
$settings = PsychologicalReportPdfBranding::settings($config);

$assert($settings['pdf_footer_label'] === 'Astro-lógica', 'footer label is Astro-lógica');
$assert($settings['include_profile_branding_logo'] === false, 'profile branding logo is off');
$assert(
    !str_contains(strtolower($settings['pdf_footer_label']), 'freeastro'),
    'footer label does not mention FreeAstroAPI'
);

$fields = PsychologicalReportPdfBranding::requestFields($config);
$assert($fields['pdf_footer_label'] === 'Astro-lógica', 'request fields footer');
$assert($fields['include_profile_branding_logo'] === false, 'request fields logo off');
$assert(($fields['include_chart_in_pdf'] ?? false) === true, 'request fields include the natal wheel');
$assert(($fields['output_format'] ?? '') === 'pdf', 'request fields ask for a PDF');

$merged = PsychologicalReportPdfBranding::applyToRequest([
    'enabled' => true,
    'pdf_footer_label' => 'FreeAstroAPI',
    'include_profile_branding_logo' => true,
], $config);
$assert($merged['enabled'] === true, 'merge keeps caller fields');
$assert($merged['pdf_footer_label'] === 'Astro-lógica', 'merge overwrites API default footer');
$assert($merged['include_profile_branding_logo'] === false, 'merge turns logo off');

$query = PsychologicalReportPdfBranding::downloadQuery($config);
$assert($query['format'] === 'pdf', 'download format pdf');
$assert($query['include_profile_branding_logo'] === 'false', 'download query logo off');
$assert($query['pdf_footer_label'] === 'Astro-lógica', 'download query footer label');
$assert(($query['include_chart_in_pdf'] ?? '') === 'true', 'download query includes the natal wheel');

$url = PsychologicalReportPdfBranding::pdfDownloadUrl(
    'https://api.freeastroapi.com',
    'fb1bd314-0fd6-4a2e-8b33-42c93be138fd',
    $config
);
$assert(str_contains($url, '/api/v1/natal/report/fb1bd314-0fd6-4a2e-8b33-42c93be138fd?'), 'download URL path');
$assert(str_contains($url, 'include_profile_branding_logo=false'), 'download URL logo off');
$assert(str_contains($url, 'pdf_footer_label='), 'download URL footer param');
$assert(!str_contains($url, 'FreeAstroAPI'), 'download URL has no FreeAstroAPI footer');

if ($fail > 0) {
    fwrite(STDERR, "smoke-psychological-report-branding: {$fail} failure(s)\n");
    exit(1);
}

echo "smoke-psychological-report-branding: ok\n";
exit(0);
