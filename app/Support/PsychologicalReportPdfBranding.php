<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Branding defaults for FreeAstroAPI natal psychological_report PDFs.
 *
 * Apply on report generation (POST /api/v1/natal/calculate) and on PDF
 * download (GET /api/v1/natal/report/{job_id}). Does not call the API.
 *
 * Download query documented by FreeAstroAPI / official SDKs:
 * format=pdf and include_profile_branding_logo. pdf_footer_label is a
 * generation-time field; it is also sent on the PDF URL so a restyle
 * request can carry the production footer when the API accepts it.
 */
final class PsychologicalReportPdfBranding
{
    public const DEFAULT_FOOTER_LABEL = 'Astro-lógica';

    public const DEFAULT_INCLUDE_LOGO = false;

    public const DEFAULT_REPORT_PATH = '/api/v1/natal/report';

    /**
     * @param array<string, mixed> $config Full app config or the psychological_report slice
     * @return array{pdf_footer_label: string, include_profile_branding_logo: bool, report_path: string}
     */
    public static function settings(array $config = []): array
    {
        $slice = $config['psychological_report'] ?? $config;
        if (!is_array($slice)) {
            $slice = [];
        }

        $label = $slice['pdf_footer_label'] ?? self::DEFAULT_FOOTER_LABEL;
        $label = is_string($label) ? trim($label) : '';
        if ($label === '') {
            $label = self::DEFAULT_FOOTER_LABEL;
        }

        $includeLogo = $slice['include_profile_branding_logo'] ?? self::DEFAULT_INCLUDE_LOGO;
        $includeLogo = filter_var($includeLogo, FILTER_VALIDATE_BOOLEAN);

        $path = $slice['report_path'] ?? self::DEFAULT_REPORT_PATH;
        $path = is_string($path) && $path !== '' ? $path : self::DEFAULT_REPORT_PATH;

        return [
            'pdf_footer_label' => $label,
            'include_profile_branding_logo' => $includeLogo,
            'report_path' => $path,
        ];
    }

    /**
     * Fields to merge into psychological_report on POST /natal/calculate.
     *
     * @param array<string, mixed> $config
     * @return array{pdf_footer_label: string, include_profile_branding_logo: bool, include_chart_in_pdf: bool, output_format: string}
     */
    public static function requestFields(array $config = []): array
    {
        $settings = self::settings($config);

        return [
            'pdf_footer_label' => $settings['pdf_footer_label'],
            'include_profile_branding_logo' => $settings['include_profile_branding_logo'],
            'include_chart_in_pdf' => true,
            'output_format' => 'pdf',
        ];
    }

    /**
     * Merge branding onto an existing psychological_report payload.
     *
     * @param array<string, mixed> $psychologicalReport
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function applyToRequest(array $psychologicalReport, array $config = []): array
    {
        return array_merge($psychologicalReport, self::requestFields($config));
    }

    /**
     * Query string params for GET /natal/report/{job_id} PDF download.
     *
     * @param array<string, mixed> $config
     * @return array{format: string, include_profile_branding_logo: string, pdf_footer_label: string, include_chart_in_pdf: string}
     */
    public static function downloadQuery(array $config = []): array
    {
        $settings = self::settings($config);

        return [
            'format' => 'pdf',
            'include_profile_branding_logo' => $settings['include_profile_branding_logo'] ? 'true' : 'false',
            'pdf_footer_label' => $settings['pdf_footer_label'],
            'include_chart_in_pdf' => 'true',
        ];
    }

    /**
     * Absolute PDF URL for a completed report job.
     *
     * @param array<string, mixed> $config
     */
    public static function pdfDownloadUrl(string $baseUrl, string $jobId, array $config = []): string
    {
        $settings = self::settings($config);
        $base = rtrim($baseUrl, '/');
        $path = '/' . ltrim($settings['report_path'], '/');
        $job = rawurlencode($jobId);

        return $base . $path . '/' . $job . '?' . http_build_query(self::downloadQuery($config));
    }
}
