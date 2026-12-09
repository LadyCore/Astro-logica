<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Services\RelationshipReportPdfService;
use App\Support\BirthForm;
use App\Support\ChartSvgEmbedder;
use App\Support\SynastryMeanings;

final class SynastryController extends Controller
{
    /**
     * Sinastría: two natal charts interacting (bi-wheel + brief aspects).
     */
    public function index(): void
    {
        $defaults = BirthForm::coupleDefaults($this->config);
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $couple = $submitted
            ? BirthForm::coupleFromRequest($_POST, $defaults)
            : $defaults;

        $chartSvg = null;
        $summary = [
            'scores' => [],
            'archetype' => null,
            'aspects' => [],
        ];
        $error = null;
        $astro = new AstroService($this->config);
        $locale = $this->lang();
        $report = new RelationshipReportPdfService($this->config);
        $templateReady = $report->synastryTemplateExists();
        $embedReady = ChartSvgEmbedder::environmentReady();
        $pdfReady = $templateReady && $embedReady;

        if ($submitted) {
            if (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } else {
                try {
                    $payloadA = BirthForm::toBirthPayload($couple['a']);
                    $payloadB = BirthForm::toBirthPayload($couple['b']);
                    $data = $astro->getSynastryData($payloadA, $payloadB);
                    if (!empty($data['error'])) {
                        throw new \RuntimeException(
                            is_string($data['message'] ?? null)
                                ? (string) $data['message']
                                : $this->t('api.chart_missing')
                        );
                    }
                    $summary = SynastryMeanings::summarize($data, $locale);
                    usleep(1_100_000);
                    $chartSvg = $astro->getSynastryChartSvg($payloadA, $payloadB, 'ivory-ink');
                    if ($chartSvg === null) {
                        $error = $this->t('api.chart_missing');
                    }
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $this->view('cartas/sinastria', [
            'title' => $this->t('synastry.title'),
            'pageClass' => 'page-cartas page-sinastria',
            'activeNav' => 'cartas',
            'activeCard' => 'sinastria',
            'couple' => $couple,
            'submitted' => $submitted,
            'chartSvg' => $chartSvg,
            'summary' => $summary,
            'error' => $error,
            'apiReady' => $astro->hasApiKey(),
            'pdfTemplateReady' => $templateReady,
            'pdfReady' => $pdfReady,
            'canDownloadPdf' => $astro->hasApiKey() && $pdfReady,
        ]);
    }

    /**
     * POST /sinastria/pdf — generate & download the synastry report from the Canva template.
     */
    public function pdf(): void
    {
        $defaults = BirthForm::coupleDefaults($this->config);
        $couple = BirthForm::coupleFromRequest($_POST, $defaults);
        $locale = $this->lang();
        $astro = new AstroService($this->config);
        $report = new RelationshipReportPdfService($this->config);

        if (!$astro->hasApiKey()) {
            $this->pdfError($this->t('api.missing'), $couple);
            return;
        }
        if (!$report->synastryTemplateExists()) {
            $this->pdfError($this->t('synastry.pdf_missing'), $couple);
            return;
        }
        if (!ChartSvgEmbedder::environmentReady()) {
            $this->pdfError($this->t('synastry.pdf_embed_deps'), $couple);
            return;
        }

        try {
            $payloadA = BirthForm::toBirthPayload($couple['a']);
            $payloadB = BirthForm::toBirthPayload($couple['b']);
            $data = $astro->getSynastryData($payloadA, $payloadB);
            if (!empty($data['error'])) {
                throw new \RuntimeException(
                    is_string($data['message'] ?? null)
                        ? (string) $data['message']
                        : $this->t('api.chart_missing')
                );
            }
            $summary = SynastryMeanings::summarize($data, $locale);
            if (
                ($summary['scores'] ?? []) === []
                && ($summary['archetype'] ?? null) === null
                && ($summary['aspects'] ?? []) === []
            ) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            usleep(1_100_000);
            $chartSvg = $astro->getSynastryChartSvg($payloadA, $payloadB, 'ivory-ink');
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                usleep(2_000_000);
                $chartSvg = $astro->getSynastryChartSvg($payloadA, $payloadB, 'ivory-ink');
            }
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            $report->downloadSynastry($couple, $summary, $locale, $chartSvg);
            exit;
        } catch (\Throwable $e) {
            $this->pdfError($e->getMessage(), $couple);
        }
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     */
    private function pdfError(string $message, array $couple): void
    {
        $astro = new AstroService($this->config);
        $report = new RelationshipReportPdfService($this->config);
        $templateReady = $report->synastryTemplateExists();
        $pdfReady = $templateReady && ChartSvgEmbedder::environmentReady();
        $this->view('cartas/sinastria', [
            'title' => $this->t('synastry.title'),
            'pageClass' => 'page-cartas page-sinastria',
            'activeNav' => 'cartas',
            'activeCard' => 'sinastria',
            'couple' => $couple,
            'submitted' => true,
            'chartSvg' => null,
            'summary' => ['scores' => [], 'archetype' => null, 'aspects' => []],
            'error' => $message,
            'apiReady' => $astro->hasApiKey(),
            'pdfTemplateReady' => $templateReady,
            'pdfReady' => $pdfReady,
            'canDownloadPdf' => false,
        ], 422);
    }
}
