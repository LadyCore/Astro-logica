<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Services\SolarReportPdfService;
use App\Support\BirthForm;
use App\Support\ChartSvgEmbedder;
use App\Support\PlanetMeanings;

final class SolarController extends Controller
{
    public function index(): void
    {
        $defaults = BirthForm::defaults($this->config);
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $form = $submitted
            ? BirthForm::fromRequest($_POST, $defaults)
            : $defaults;

        $chartSvg = null;
        $primaryBodies = [];
        $secondaryBodies = [];
        $ascendant = null;
        $error = null;
        $astro = new AstroService($this->config);

        $locale = $this->lang();
        if ($submitted) {
            if (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } else {
                try {
                    $payload = BirthForm::toBirthPayload($form);
                    $year = (int) ($form['solar_year'] ?? date('Y'));
                    $data = $astro->getSolarReturnData($payload, $year);
                    if (!empty($data['error'])) {
                        throw new \RuntimeException(
                            is_string($data['message'] ?? null) ? (string) $data['message'] : $this->t('api.chart_missing')
                        );
                    }
                    $planets = $data['planets'] ?? [];
                    $ascendant = PlanetMeanings::ascendantFromPayload($data, $locale);
                    $split = PlanetMeanings::splitPrimarySecondary(
                        PlanetMeanings::positionsFromApi(is_array($planets) ? $planets : [], $locale),
                        $ascendant
                    );
                    $primaryBodies = $split['primary'];
                    $secondaryBodies = $split['secondary'];
                    usleep(1_100_000);
                    $chartSvg = $astro->getSolarReturnChartSvg($payload, $year, 'ivory-ink');
                    if ($chartSvg === null) {
                        $error = $this->t('api.chart_missing');
                    }
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $templateReady = (new SolarReportPdfService($this->config))->templateExists();
        $embedReady = ChartSvgEmbedder::environmentReady();
        $pdfReady = $templateReady && $embedReady;

        $this->view('cartas/revolucion-solar', [
            'title' => $this->t('solar.title'),
            'pageClass' => 'page-cartas page-revolucion-solar',
            'activeNav' => 'cartas',
            'activeCard' => 'revolucion-solar',
            'form' => $form,
            'submitted' => $submitted,
            'chartSvg' => $chartSvg,
            'primaryBodies' => $primaryBodies,
            'secondaryBodies' => $secondaryBodies,
            'ascendant' => $ascendant,
            'error' => $error,
            'apiReady' => $astro->hasApiKey(),
            'pdfTemplateReady' => $templateReady,
            'pdfReady' => $pdfReady,
            'canDownloadPdf' => $astro->hasApiKey() && $pdfReady,
        ]);
    }

    /**
     * POST /revolucion-solar/pdf — generate & download the solar return report PDF.
     */
    public function pdf(): void
    {
        $defaults = BirthForm::defaults($this->config);
        $form = BirthForm::fromRequest($_POST, $defaults);
        $payload = BirthForm::toBirthPayload($form);
        $year = (int) ($form['solar_year'] ?? date('Y'));
        $locale = $this->lang();
        $astro = new AstroService($this->config);
        $report = new SolarReportPdfService($this->config);

        if (!$astro->hasApiKey()) {
            $this->pdfError($this->t('api.missing'), $form);
            return;
        }
        if (!$report->templateExists()) {
            $this->pdfError($this->t('solar.pdf_missing'), $form);
            return;
        }
        if (!ChartSvgEmbedder::environmentReady()) {
            $this->pdfError($this->t('solar.pdf_embed_deps'), $form);
            return;
        }

        try {
            $data = $astro->getSolarReturnData($payload, $year);
            if (!empty($data['error'])) {
                throw new \RuntimeException(
                    is_string($data['message'] ?? null) ? (string) $data['message'] : $this->t('api.chart_missing')
                );
            }
            $planets = $data['planets'] ?? [];
            $bodies = PlanetMeanings::positionsFromApi(is_array($planets) ? $planets : [], $locale);
            $ascendant = PlanetMeanings::ascendantFromPayload($data, $locale);
            $split = PlanetMeanings::splitPrimarySecondary($bodies, $ascendant);
            $ordered = array_merge($split['primary'], $split['secondary']);
            if ($ordered === []) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            // Respect FreeAstroAPI soft rate-limit between solar JSON and SVG.
            usleep(2_000_000);
            $chartSvg = $astro->getSolarReturnChartSvg($payload, $year, 'ivory-ink');
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                usleep(2_500_000);
                $chartSvg = $astro->getSolarReturnChartSvg($payload, $year, 'ivory-ink');
            }
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            $report->download($payload, $ordered, $locale, $chartSvg, $year);
            exit;
        } catch (\Throwable $e) {
            $this->pdfError($e->getMessage(), $form);
        }
    }

    /**
     * Re-render the Revolución Solar page with an error when PDF generation fails.
     *
     * @param array<string, mixed> $form
     */
    private function pdfError(string $message, array $form): void
    {
        $this->view('cartas/revolucion-solar', [
            'title' => $this->t('solar.title'),
            'pageClass' => 'page-cartas page-revolucion-solar',
            'activeNav' => 'cartas',
            'activeCard' => 'revolucion-solar',
            'form' => $form,
            'submitted' => true,
            'chartSvg' => null,
            'primaryBodies' => [],
            'secondaryBodies' => [],
            'ascendant' => null,
            'error' => $message,
            'apiReady' => (new AstroService($this->config))->hasApiKey(),
            'pdfTemplateReady' => (new SolarReportPdfService($this->config))->templateExists(),
            'pdfReady' => (new SolarReportPdfService($this->config))->templateExists()
                && ChartSvgEmbedder::environmentReady(),
            'canDownloadPdf' => false,
        ], 422);
    }
}
