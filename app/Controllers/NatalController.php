<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Services\NatalReportPdfService;
use App\Support\BirthForm;
use App\Support\ChartSvgEmbedder;
use App\Support\NatalGiftStore;
use App\Support\PlanetMeanings;

final class NatalController extends Controller
{
    /**
     * Carta Astral screen: form + live wheel + interpretations.
     */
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
        $gift = null;
        $astro = new AstroService($this->config);

        $locale = $this->lang();
        if ($submitted) {
            if (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } else {
                try {
                    $payload = BirthForm::toBirthPayload($form);
                    $natal = $astro->getNatalChart($payload);
                    $planets = $natal->payload['planets'] ?? [];
                    $ascendant = PlanetMeanings::ascendantFromPayload($natal->payload, $locale);
                    $split = PlanetMeanings::splitPrimarySecondary(
                        PlanetMeanings::positionsFromApi(is_array($planets) ? $planets : [], $locale),
                        $ascendant
                    );
                    $primaryBodies = $split['primary'];
                    $secondaryBodies = $split['secondary'];
                    usleep(1_100_000);
                    $chartSvg = $astro->getBirthChartSvg($payload, 'ivory-ink');
                    if ($chartSvg === null) {
                        $error = $this->t('api.chart_missing');
                    } else {
                        // Winner popup only after a successful natal wheel, and only when a
                        // report credit is available. Never calls natal/report.
                        $gift = NatalGiftStore::considerSuccessfulNatal($this->config, $form);
                    }
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $templateReady = (new NatalReportPdfService($this->config))->templateExists();
        $embedReady = ChartSvgEmbedder::environmentReady();
        $pdfReady = $templateReady && $embedReady;

        $this->view('cartas/carta-astral', [
            'title' => $this->t('carta.title'),
            'pageClass' => 'page-cartas page-carta-astral',
            'activeNav' => 'cartas',
            'activeCard' => 'carta-astral',
            'form' => $form,
            'submitted' => $submitted,
            'chartSvg' => $chartSvg,
            'primaryBodies' => $primaryBodies,
            'secondaryBodies' => $secondaryBodies,
            'error' => $error,
            'apiReady' => $astro->hasApiKey(),
            'pdfTemplateReady' => $templateReady,
            'pdfReady' => $pdfReady,
            // Download recalculates natal data; needs API + template + embed backends.
            'canDownloadPdf' => $astro->hasApiKey() && $pdfReady,
            'gift' => $gift,
        ]);
    }

    /**
     * POST /carta-astral/pdf — generate & download the natal report PDF from the Canva template.
     */
    public function pdf(): void
    {
        $defaults = BirthForm::defaults($this->config);
        $form = BirthForm::fromRequest($_POST, $defaults);
        $payload = BirthForm::toBirthPayload($form);
        $locale = $this->lang();
        $astro = new AstroService($this->config);
        $report = new NatalReportPdfService($this->config);

        if (!$astro->hasApiKey()) {
            $this->pdfError($this->t('api.missing'), $form);
            return;
        }
        if (!$report->templateExists()) {
            $this->pdfError($this->t('carta.pdf_missing'), $form);
            return;
        }
        if (!ChartSvgEmbedder::environmentReady()) {
            $this->pdfError($this->t('carta.pdf_embed_deps'), $form);
            return;
        }

        try {
            $natal = $astro->getNatalChart($payload);
            $planets = $natal->payload['planets'] ?? [];
            $bodies = PlanetMeanings::positionsFromApi(is_array($planets) ? $planets : [], $locale);
            $ascendant = PlanetMeanings::ascendantFromPayload($natal->payload, $locale);
            $split = PlanetMeanings::splitPrimarySecondary($bodies, $ascendant);
            $ordered = array_merge($split['primary'], $split['secondary']);
            if ($ordered === []) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            // Respect FreeAstroAPI soft rate-limit between natal JSON and SVG.
            usleep(2_000_000);
            $chartSvg = $astro->getBirthChartSvg($payload, 'ivory-ink');
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                usleep(2_500_000);
                $chartSvg = $astro->getBirthChartSvg($payload, 'ivory-ink');
            }
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            $report->download($payload, $ordered, $locale, $chartSvg);
            exit;
        } catch (\Throwable $e) {
            $this->pdfError($e->getMessage(), $form);
        }
    }

    /**
     * Re-render the Carta Astral page with an error when PDF generation fails.
     *
     * @param array<string, mixed> $form
     */
    private function pdfError(string $message, array $form): void
    {
        $this->view('cartas/carta-astral', [
            'title' => $this->t('carta.title'),
            'pageClass' => 'page-cartas page-carta-astral',
            'activeNav' => 'cartas',
            'activeCard' => 'carta-astral',
            'form' => $form,
            'submitted' => true,
            'chartSvg' => null,
            'primaryBodies' => [],
            'secondaryBodies' => [],
            'error' => $message,
            'apiReady' => (new AstroService($this->config))->hasApiKey(),
            'pdfTemplateReady' => (new NatalReportPdfService($this->config))->templateExists(),
            'pdfReady' => (new NatalReportPdfService($this->config))->templateExists()
                && ChartSvgEmbedder::environmentReady(),
            'canDownloadPdf' => false,
            'gift' => null,
        ], 422);
    }
}
