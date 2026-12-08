<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\ChineseZodiac;

final class ChineseHoroscopeController extends Controller
{
    public function index(): void
    {
        $astro = new AstroService($this->config);
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            || isset($_GET['birth_date'])
            || isset($_GET['birth_year']);
        $source = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;

        $birthYear = trim((string) ($source['birth_year'] ?? ''));
        $birthDate = trim((string) ($source['birth_date'] ?? ''));

        $result = null;
        $error = null;
        $queryDate = null;

        if ($submitted) {
            $queryDate = $this->resolveQueryDate($birthDate, $birthYear);
            if ($queryDate === null) {
                $error = $this->t('chinese.error_date');
            } elseif (!$astro->hasApiKey()) {
                $error = $this->t('api.missing');
            } else {
                $raw = $astro->getChineseCalendar($queryDate);
                if (!empty($raw['error'])) {
                    $error = is_string($raw['message'] ?? null)
                        ? (string) $raw['message']
                        : $this->t('chinese.error_api');
                } else {
                    $result = ChineseZodiac::fromCalendar($raw, $this->lang());
                    if ($result === null) {
                        $error = $this->t('chinese.error_api');
                    }
                }
            }
        }

        $this->view('cartas/horoscopo-chino', [
            'title' => $this->t('chinese.title'),
            'pageClass' => 'page-cartas page-horoscopo-chino',
            'activeNav' => 'horoscopo-chino',
            'activeCard' => 'horoscopo-chino',
            'form' => [
                'birth_year' => $birthYear,
                'birth_date' => $birthDate,
            ],
            'submitted' => $submitted,
            'queryDate' => $queryDate,
            'result' => $result,
            'error' => $error,
            'apiReady' => $astro->hasApiKey(),
        ]);
    }

    private function resolveQueryDate(string $birthDate, string $birthYear): ?string
    {
        if ($birthDate !== '') {
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
            if ($dt instanceof \DateTimeImmutable && $dt->format('Y-m-d') === $birthDate) {
                $year = (int) $dt->format('Y');
                if ($year >= 1900 && $year <= 2100) {
                    return $birthDate;
                }
            }
            return null;
        }

        if ($birthYear !== '' && preg_match('/^\d{4}$/', $birthYear)) {
            $year = (int) $birthYear;
            if ($year >= 1900 && $year <= 2100) {
                // Mid-year avoids Jan/Feb lunar-boundary ambiguity when only the year is known.
                return sprintf('%04d-06-15', $year);
            }
        }

        return null;
    }
}
