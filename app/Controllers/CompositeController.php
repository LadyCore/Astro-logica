<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Services\RelationshipReportPdfService;
use App\Support\BirthForm;
use App\Support\ChartSvgEmbedder;
use App\Support\CompositeMidpoints;

final class CompositeController extends Controller
{
    /**
     * Carta compuesta: midpoint “third entity” chart of the bond.
     */
    public function index(): void
    {
        $defaults = BirthForm::coupleDefaults($this->config);
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $couple = $submitted
            ? BirthForm::coupleFromRequest($_POST, $defaults)
            : $defaults;

        $chartSvg = null;
        $primaryBodies = [];
        $secondaryBodies = [];
        $error = null;
        $astro = new AstroService($this->config);
        $locale = $this->lang();
        $report = new RelationshipReportPdfService($this->config);
        $templateReady = $report->compositeTemplateExists();
        $embedReady = ChartSvgEmbedder::environmentReady();
        $pdfReady = $templateReady && $embedReady;

        if ($submitted) {
            if (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } else {
                try {
                    $payloadA = BirthForm::toBirthPayload($couple['a']);
                    $payloadB = BirthForm::toBirthPayload($couple['b']);
                    $pair = $astro->getCompositeNatalPair($payloadA, $payloadB);
                    if (!empty($pair['error'])) {
                        throw new \RuntimeException(
                            is_string($pair['message'] ?? null)
                                ? (string) $pair['message']
                                : $this->t('api.chart_missing')
                        );
                    }
                    $split = CompositeMidpoints::fromNatalPayloads(
                        is_array($pair['person_a'] ?? null) ? $pair['person_a'] : [],
                        is_array($pair['person_b'] ?? null) ? $pair['person_b'] : [],
                        $locale
                    );
                    $primaryBodies = $split['primary'];
                    $secondaryBodies = $split['secondary'];
                    usleep(1_100_000);
                    $chartSvg = $astro->getCompositeChartSvg($payloadA, $payloadB, 'ivory-ink');
                    if ($chartSvg === null) {
                        $error = $this->t('api.chart_missing');
                    }
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $this->view('cartas/carta-compuesta', [
            'title' => $this->t('composite.title'),
            'pageClass' => 'page-cartas page-carta-compuesta',
            'activeNav' => 'cartas',
            'activeCard' => 'carta-compuesta',
            'couple' => $couple,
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
     * POST /carta-compuesta/pdf — generate & download the composite report from the Canva template.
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
        if (!$report->compositeTemplateExists()) {
            $this->pdfError($this->t('composite.pdf_missing'), $couple);
            return;
        }
        if (!ChartSvgEmbedder::environmentReady()) {
            $this->pdfError($this->t('composite.pdf_embed_deps'), $couple);
            return;
        }

        try {
            $payloadA = BirthForm::toBirthPayload($couple['a']);
            $payloadB = BirthForm::toBirthPayload($couple['b']);
            $pair = $astro->getCompositeNatalPair($payloadA, $payloadB);
            if (!empty($pair['error'])) {
                throw new \RuntimeException(
                    is_string($pair['message'] ?? null)
                        ? (string) $pair['message']
                        : $this->t('api.chart_missing')
                );
            }
            $split = CompositeMidpoints::fromNatalPayloads(
                is_array($pair['person_a'] ?? null) ? $pair['person_a'] : [],
                is_array($pair['person_b'] ?? null) ? $pair['person_b'] : [],
                $locale
            );
            $ordered = array_merge($split['primary'], $split['secondary']);
            if ($ordered === []) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            usleep(1_100_000);
            $chartSvg = $astro->getCompositeChartSvg($payloadA, $payloadB, 'ivory-ink');
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                usleep(2_000_000);
                $chartSvg = $astro->getCompositeChartSvg($payloadA, $payloadB, 'ivory-ink');
            }
            if ($chartSvg === null || !str_contains($chartSvg, '<svg')) {
                throw new \RuntimeException($this->t('api.chart_missing'));
            }
            $report->downloadComposite($couple, $ordered, $locale, $chartSvg);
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
        $templateReady = $report->compositeTemplateExists();
        $pdfReady = $templateReady && ChartSvgEmbedder::environmentReady();
        $this->view('cartas/carta-compuesta', [
            'title' => $this->t('composite.title'),
            'pageClass' => 'page-cartas page-carta-compuesta',
            'activeNav' => 'cartas',
            'activeCard' => 'carta-compuesta',
            'couple' => $couple,
            'submitted' => true,
            'chartSvg' => null,
            'primaryBodies' => [],
            'secondaryBodies' => [],
            'error' => $message,
            'apiReady' => $astro->hasApiKey(),
            'pdfTemplateReady' => $templateReady,
            'pdfReady' => $pdfReady,
            'canDownloadPdf' => false,
        ], 422);
    }
}
