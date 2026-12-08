<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\BirthForm;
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
        ]);
    }
}
