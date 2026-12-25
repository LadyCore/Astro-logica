<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AstroService;
use App\Support\ChineseZodiac;
use App\Support\ProductosServicios;
use App\Support\SolarSeason;

final class HomeController extends Controller
{
    public function index(): void
    {
        $astro = new AstroService($this->config);
        $sky = $astro->getDailySky();
        $seasonMoment = $this->seasonMoment();

        $isEs = $this->lang() !== 'en';
        $formatter = new \IntlDateFormatter(
            $isEs ? 'es_AR' : 'en_US',
            \IntlDateFormatter::FULL,
            \IntlDateFormatter::NONE,
            $this->config['timezone'],
            \IntlDateFormatter::GREGORIAN,
            $isEs ? "'Hoy,' d 'de' MMMM 'de' yyyy" : "'Today,' MMMM d, yyyy"
        );
        $momentLabel = $formatter->format($sky->moment) ?: $sky->moment->format('Y-m-d');

        $usingLiveApi = $sky->source === 'api';
        $showDemoNoKeyBadge = $sky->source === 'mock';
        $skySourceLabel = match ($sky->source) {
            'api' => $this->t('hoy.live'),
            'mock-fallback' => $this->t('hoy.demo_fallback'),
            default => $this->t('hoy.demo'),
        };

        $this->view('home/index', [
            'title' => $this->t('nav.home'),
            'sky' => $sky,
            'momentLabel' => \mb_strtoupper($momentLabel, 'UTF-8'),
            'usingLiveApi' => $usingLiveApi,
            'showDemoNoKeyBadge' => $showDemoNoKeyBadge,
            'skySourceLabel' => $skySourceLabel,
            'season' => $this->zodiacSeason($astro, $seasonMoment),
            'seasonPodcast' => $this->seasonPodcast(),
            'chineseYear' => $this->chineseYearOfMoment($astro, $sky->moment),
            'pageClass' => 'page-home',
            'activeNav' => 'inicio',
        ]);
    }

    /**
     * Current Chinese animal year (lunar_new_year) for the home teaser.
     *
     * @return array{animal_slug:string,animal:string,element:string,blurb:string,hook:string}|null
     */
    private function chineseYearOfMoment(AstroService $astro, \DateTimeImmutable $moment): ?array
    {
        if (!$astro->hasApiKey()) {
            // Graceful static fallback so the teaser still reads as product UI.
            $fallbackSlug = 'horse'; // 2026
            return [
                'animal_slug' => $fallbackSlug,
                'animal' => ChineseZodiac::animalName($fallbackSlug, $this->lang()),
                'element' => ChineseZodiac::elementName('fire', $this->lang()),
                'blurb' => ChineseZodiac::animalBlurb($fallbackSlug),
                'hook' => $this->t('chinese.home_hook', [
                    'animal' => ChineseZodiac::animalName($fallbackSlug, $this->lang()),
                ]),
            ];
        }

        $date = $moment->format('Y-m-d');
        $raw = $astro->getChineseCalendar($date);
        if (empty($raw['error'])) {
            $parsed = ChineseZodiac::fromCalendar($raw, $this->lang());
            if ($parsed !== null) {
                return [
                    'animal_slug' => $parsed['animal_slug'],
                    'animal' => $parsed['animal'],
                    'element' => $parsed['element'],
                    'blurb' => $parsed['blurb'],
                    'hook' => $this->t('chinese.home_hook', ['animal' => $parsed['animal']]),
                ];
            }
        }

        // Keep the teaser visible even if the calendar call fails.
        $fallbackSlug = 'horse';
        $animal = ChineseZodiac::animalName($fallbackSlug, $this->lang());
        return [
            'animal_slug' => $fallbackSlug,
            'animal' => $animal,
            'element' => ChineseZodiac::elementName('fire', $this->lang()),
            'blurb' => ChineseZodiac::animalBlurb($fallbackSlug),
            'hook' => $this->t('chinese.home_hook', ['animal' => $animal]),
        ];
    }

    /**
     * Wall clock for the season block. The daily-sky cache can lag by minutes,
     * and the Sun's ingress is an instant, not a calendar day.
     */
    private function seasonMoment(): \DateTimeImmutable
    {
        $tz = new \DateTimeZone((string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires'));
        if (!empty($this->config['debug'])) {
            $raw = trim((string) ($_GET['at'] ?? ''));
            if ($raw !== '') {
                try {
                    return (new \DateTimeImmutable($raw, $tz))->setTimezone($tz);
                } catch (\Exception) {
                    // Ignore an invalid debug clock and use now.
                }
            }
        }

        return new \DateTimeImmutable('now', $tz);
    }

    /**
     * Current tropical season from the Sun's real ingress, including the hour.
     *
     * @return array{slug:string,name:string,range:string,blurb:string,glyph:string,starts_at:string,ends_at:?string}
     */
    private function zodiacSeason(AstroService $astro, \DateTimeImmutable $moment): array
    {
        $tz = (string) ($this->config['timezone'] ?? 'America/Argentina/Buenos_Aires');

        return SolarSeason::forMoment($moment, $astro->getSolarIngresses($moment), $tz);
    }

    /**
     * Spotify show for the home season block. Query strings are dropped.
     *
     * @return array{show_url:string,embed_url:string,show_id:string}|null
     */
    private function seasonPodcast(): ?array
    {
        $url = ProductosServicios::publicUrl($this->config['season_podcast']['show_url'] ?? '');
        if ($url === null || !preg_match('#^https://open\.spotify\.com/show/([A-Za-z0-9]+)$#', $url, $match)) {
            return null;
        }

        $showId = $match[1];

        return [
            'show_url' => $url,
            'embed_url' => 'https://open.spotify.com/embed/show/' . $showId . '?theme=0',
            'show_id' => $showId,
        ];
    }
}
