<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\BirthForm;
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
        ]);
    }
}
