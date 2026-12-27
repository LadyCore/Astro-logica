<?php

declare(strict_types=1);

/**
 * FreeAstroAPI natal psychological_report PDF branding.
 *
 * Production downloads must show Astro-lógica in the footer, without the
 * API-key owner's FreeAstroAPI profile logo. Future report POST/GET calls
 * should merge App\Support\PsychologicalReportPdfBranding rather than
 * sending API defaults (footer "FreeAstroAPI", logo on).
 *
 * Docs: https://www.freeastroapi.com/docs/western/reports
 */
return [
    'pdf_footer_label' => 'Astro-lógica',
    'include_profile_branding_logo' => false,
    'report_path' => '/api/v1/natal/report',
    // GET only. Used before the gift popup is shown; does not spend a credit.
    'credits_path' => '/api/v1/natal/report-credits',
];
