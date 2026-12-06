<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Services\TransitReportPdfService;
use App\Support\BirthForm;
use App\Support\ChartSvgEmbedder;
use App\Support\PlanetMeanings;

final class TransitController extends Controller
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
        $error = null;
        $astro = new AstroService($this->config);

        $locale = $this->lang();
        if ($submitted) {
            if (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } else {
                try {
                    $payload = BirthForm::toBirthPayload($form);
                    $when = (string) ($form['transit_date'] ?? '');
                    $data = $astro->getTransitsData($payload, $when !== '' ? $when : null);
                    if (!empty($data['error'])) {
                        throw new \RuntimeException(
                            is_string($data['message'] ?? null) ? (string) $data['message'] : $this->t('api.chart_missing')
                        );
                    }
                    $planets = $data['transit_planets'] ?? [];
                    $split = PlanetMeanings::splitPrimarySecondary(
                        PlanetMeanings::positionsFromApi(is_array($planets) ? $planets : [], $locale)
                    );
                    $primaryBodies = $split['primary'];
                    $secondaryBodies = $split['secondary'];
                    usleep(1_100_000);
                    $chartSvg = $astro->getTransitChartSvg($payload, $when !== '' ? $when : null, 'ivory-ink');
                    if ($chartSvg === null) {
                        $error = $this->t('api.chart_missing');
                    }
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $templateReady = (new TransitReportPdfService($this->config))->templateExists();
        $embedReady = ChartSvgEmbedder::environmentReady();
        $pdfReady = $templateReady && $embedReady;

        $this->view('cartas/transitos', [
            'title' => $this->t('transit.title'),
            'pageClass' => 'page-cartas page-transitos',
            'activeNav' => 'cartas',
            'activeCard' => 'transitos',
            'form' => $form,
            'submitted' => $submitted,
            'chartSvg' => $chartSvg,
            'primaryBodies' => $primaryBodies,
            'secondaryBodies' => $secondaryBodies,
            'error' => $error,
            'apiReady' => $astro->hasApiKey(),
            'pdfTemplateReady' => $templateReady,
            'pdfReady' => $pdfReady,
            'canDownloadPdf' => $astro->hasApiKey() && $pdfReady,
        ]);
    }

    /**
     * POST /transitos/pdf — generate & download the transits report PDF.
     */
    public function pdf(): void
    {
        $defaults = BirthForm::defaults($this->config);
        $form = BirthForm::fromRequest($_POST, $defaults);
        $payload = BirthForm::toBirthPayload($form);
        $when = (string) ($form['transit_date'] ?? '');
        $locale = $this->lang();
        $astro = new AstroService($this->config);
        $report = new TransitReportPdfService($this->config);

        if (!$astro->hasApiKey()) {
            $this->pdfError($this->t('api.missing'), $form);
            return;
        }
        if (!$report->templateExists()) {
            $this->pdfError($this->t('transit.pdf_missing'), $form);
            return;
        }
        if (!ChartSvgEmbedder::environmentReady()) {
            $this->pdfError($this->t('transit.pdf_embed_deps'), $form);
            return;
        }

        try {
            $data = $astro->getTransitsData($payload, $when !== '' ? $when : null);
            if (!empty($data['error'])) {
                throw new \RuntimeException(
                    is_string($data['message'] ?? null) ? (string) $data['message'] : $this->t('api.chart_missing')
                );
            }
            $planets = $data['transit_planets'] ?? [];
            $bodies = PlanetMeanings::positionsFromApi(is_array($planets) ? $planets : [], $locale);
            $split = PlanetMeanings::splitPrimarySecondary($bodies);
            $ordered = array_merge($split['primary'], $split['secondary']);
            if ($ordered === []) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            // Respect FreeAstroAPI soft rate-limit between transit JSON and SVG.
            usleep(2_000_000);
            $chartSvg = $astro->getTransitChartSvg($payload, $when !== '' ? $when : null, 'ivory-ink');
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                usleep(2_500_000);
                $chartSvg = $astro->getTransitChartSvg($payload, $when !== '' ? $when : null, 'ivory-ink');
            }
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            $report->download($payload, $ordered, $locale, $chartSvg, $when !== '' ? $when : null);
            exit;
        } catch (\Throwable $e) {
            $this->pdfError($e->getMessage(), $form);
        }
    }

    /**
     * Re-render the Tránsitos page with an error when PDF generation fails.
     *
     * @param array<string, mixed> $form
     */
    private function pdfError(string $message, array $form): void
    {
        $this->view('cartas/transitos', [
            'title' => $this->t('transit.title'),
            'pageClass' => 'page-cartas page-transitos',
            'activeNav' => 'cartas',
            'activeCard' => 'transitos',
            'form' => $form,
            'submitted' => true,
            'chartSvg' => null,
            'primaryBodies' => [],
            'secondaryBodies' => [],
            'error' => $message,
            'apiReady' => (new AstroService($this->config))->hasApiKey(),
            'pdfTemplateReady' => (new TransitReportPdfService($this->config))->templateExists(),
            'pdfReady' => (new TransitReportPdfService($this->config))->templateExists()
                && ChartSvgEmbedder::environmentReady(),
            'canDownloadPdf' => false,
        ], 422);
    }
}
