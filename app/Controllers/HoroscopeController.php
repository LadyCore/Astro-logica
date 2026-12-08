<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\BirthForm;
use App\Support\HoroscopeLocalizer;
use App\Support\LiveSkyAligner;

/**
 * Weekly horoscope by sun sign (replaces the former daily-by-sign surface).
 */
final class HoroscopeController extends Controller
{
    public function index(): void
    {
        $defaults = BirthForm::defaults($this->config);
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            || isset($_GET['sign']);
        $source = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;
        $form = $submitted
            ? BirthForm::fromRequest($source, $defaults)
            : $defaults;

        $horoscope = null;
        $error = null;
        $sky = null;
        $period = null;
        $days = [];
        $astro = new AstroService($this->config);

        if ($submitted) {
            if (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } else {
                $sky = $astro->getDailySky();
                if ($sky->source === 'api') {
                    usleep(1_100_000);
                }

                // Provider languages: en/fr/it/hi/ar (no Spanish). Fetch EN, then force ES localizer.
                $raw = $astro->getWeeklySignHoroscope((string) $form['sign'], null, 'en');
                if (!empty($raw['error'])) {
                    $error = is_string($raw['message'] ?? null)
                        ? (string) $raw['message']
                        : $this->t('api.chart_missing');
                } else {
                    $data = $raw['data'] ?? $raw;
                    if (is_array($data)) {
                        $uiLang = $this->lang();
                        // Weekly product copy is Spanish-first; still honor explicit ?lang=en.
                        $localizeLang = $uiLang === 'en' ? 'en' : 'es';
                        $localized = (new HoroscopeLocalizer())->localize($data, $localizeLang);
                        if ($sky !== null) {
                            $localized = (new LiveSkyAligner())->align($localized, $sky, $localizeLang);
                        }
                        $horoscope = $localized;
                        $period = is_array($localized['period'] ?? null) ? $localized['period'] : null;
                        $days = is_array($localized['days'] ?? null) ? $localized['days'] : [];
                    }
                }
            }
        }

        $this->view('cartas/tu-horoscopo', [
            'title' => $this->t('horoscope.title'),
            'pageClass' => 'page-cartas page-horoscopo page-horoscopo-semanal',
            'activeNav' => 'horoscopo',
            'activeCard' => 'horoscope-weekly',
            'form' => $form,
            'submitted' => $submitted,
            'horoscope' => $horoscope,
            'period' => $period,
            'days' => $days,
            'sky' => $sky,
            'error' => $error,
            'apiReady' => $astro->hasApiKey(),
        ]);
    }
}
