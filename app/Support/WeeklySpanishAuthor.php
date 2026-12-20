<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Authors weekly horoscope prose in Rioplatense Spanish from structured fields only.
 *
 * FreeAstroAPI daily/sign returns English free-text themes, methods, and aspect blurbs.
 * Lexicon string-replace cannot keep up. This class extracts planet id, house number,
 * life-area focus and scores, then writes Spanish templates — never pasting API English.
 */
final class WeeklySpanishAuthor
{
    /** @var list<string> */
    private const FOCUS_KEYS = ['love', 'career', 'money', 'health'];

    /**
     * Rewrite a weekly (or weekly-personal) payload so every user-facing string is Spanish.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function author(array $data): array
    {
        $sign = PlanetMeanings::normalizeSignId((string) ($data['sign'] ?? ''));
        $scores = is_array($data['scores'] ?? null) ? $data['scores'] : [];

        if (isset($data['days']) && is_array($data['days'])) {
            $data['days'] = $this->authorDays($data['days'], $sign);
        }
        if (
            isset($data['personal']) && is_array($data['personal'])
            && isset($data['personal']['days']) && is_array($data['personal']['days'])
        ) {
            $data['personal']['days'] = $this->authorDays($data['personal']['days'], $sign);
            if (isset($data['personal']['focus_areas']) && is_array($data['personal']['focus_areas'])) {
                $data['personal']['focus_areas'] = $this->authorFocusAreas(
                    $data['personal']['focus_areas'],
                    $sign,
                    $scores
                );
            }
        }

        $days = is_array($data['days'] ?? null)
            ? $data['days']
            : (is_array($data['personal']['days'] ?? null) ? $data['personal']['days'] : []);

        $content = is_array($data['content'] ?? null) ? $data['content'] : [];
        $panorama = $this->authorPanorama($sign, $scores, $days);
        $content['weekly_summary'] = $panorama;
        $content['text'] = $panorama;
        $content['overview'] = $panorama;
        $content['summary'] = $panorama;
        // Theme: map known codes only; otherwise a Spanish focus label (LiveSkyAligner may overwrite).
        $content['theme'] = $this->themeEs((string) ($content['theme'] ?? ''), $scores);
        $content['keywords'] = $this->keywordsEs(
            is_array($content['keywords'] ?? null) ? $content['keywords'] : [],
            $scores
        );
        $content['supporting_insights'] = $this->insightsEs($sign, $scores, $days);
        foreach (['love', 'career', 'money', 'health', 'general'] as $area) {
            unset($content[$area]);
        }
        $data['content'] = $content;

        if (isset($data['lucky']) && is_array($data['lucky'])) {
            $data['lucky'] = $this->luckyEs($data['lucky']);
        }

        return $data;
    }

    /**
     * Patterns / tokens that must never appear in rendered weekly Spanish HTML.
     * Shared with the smoke CLI so product and CI stay aligned.
     *
     * @return list<string>
     */
    public static function englishBanPatterns(): array
    {
        return [
            // English planet names that differ from Spanish (Venus is identical — not banned).
            '/\bMars\b/u',
            '/\bMoon\b/u',
            '/\bSun\b/u',
            '/\bMercury\b/u',
            '/\bJupiter\b/u',
            '/\bSaturn\b/u',
            '/\bUranus\b/u',
            '/\bNeptune\b/u',
            '/\bPluto\b/u',
            // Lifestyle / template English leftovers.
            '/\broutine\b/iu',
            '/\brest\b/iu',
            '/\benergy\b/iu',
            '/\bactive\b/iu',
            '/\bhouse\b/iu',
            '/\bPerspective\b/u',
            '/\bMomentum\b/u',
            '/\bworks best\b/iu',
            '/\byour ruler\b/iu',
            '/\bactivating your\b/iu',
            '/\bprioritizes\b/iu',
            '/\bCenter your\b/iu',
            '/\bconvert momentum\b/iu',
            '/\bconcrete results\b/iu',
            '/\bresource stewardship\b/iu',
            '/\bstructure and execution\b/iu',
            '/\bfollow-through\b/iu',
            '/\bpicks up the\b/iu',
            '/\bthrough a\b/iu',
            '/\bfire lens\b/iu',
            '/\bearth lens\b/iu',
            '/\bair lens\b/iu',
            '/\bwater lens\b/iu',
            '/\bWith the Moon\b/iu',
            '/\bif you stay\b/iu',
            '/\bamplified desire\b/iu',
            '/\bcomfort purchases\b/iu',
            '/\bvisible action\b/iu',
            '/\bbounded risk\b/iu',
            '/\bsteady pacing\b/iu',
            '/\bclear directness\b/iu',
            '/\bprofessional direction\b/iu',
            '/\bEmotional\b/u',
            '/\bPracticality\b/u',
            '/\bSensuality\b/u',
            '/\bRealignment\b/u',
            '/\bInitiative\b/u',
            '/\bBoldness\b/u',
            '/\bStability\b/u',
            '/\bGrowth\b/u',
            '/\bClarity\b/u',
            '/\bFocus\b/u',
            '/\bConjunction\b/u',
            '/\bOpposition\b/u',
            '/\bTrine\b/u',
            '/\bSquare\b/u',
            '/\bSextile\b/u',
            // Personalized weekly theme chips (never paste into ES day cards).
            '/\bGrowth\s*&\s*Opportunity\b/iu',
            '/\bDaily Climate\b/iu',
            '/\bMind\s*&\s*Decisions\b/iu',
            '/\bHealth\s*&\s*Recovery\b/iu',
            '/\bResources\s*&\s*Money\b/iu',
            '/\bRelationships\s*&\s*Bonds\b/iu',
            '/\bAction\s*&\s*Energy\b/iu',
            '/\bStructure\s*&\s*Career\b/iu',
            '/\bBackground Themes\b/iu',
            '/\bTransit Yod\b/iu',
        ];
    }

    /**
     * @param string $htmlOrText Combined day + panorama user-facing copy
     * @return list<string> Human-readable leak descriptions
     */
    public static function findEnglishLeaks(string $htmlOrText): array
    {
        $leaks = [];
        foreach (self::englishBanPatterns() as $pattern) {
            if (preg_match($pattern, $htmlOrText, $m)) {
                $leaks[] = $m[0];
            }
        }

        return array_values(array_unique($leaks));
    }

    /**
     * @param list<mixed> $days
     * @return list<mixed>
     */
    private function authorDays(array $days, string $sign): array
    {
        $out = [];
        $seen = [];
        foreach ($days as $i => $day) {
            if (!is_array($day)) {
                $out[] = $day;
                continue;
            }
            $facts = $this->extractDayFacts($day, $sign);
            $weekday = (string) ($day['weekday'] ?? '');
            $weekdayLabel = $this->weekdayEs($weekday);
            $day['weekday_label'] = $weekdayLabel;

            $text = $this->dayBlurb($facts, $weekdayLabel, (int) $i, $sign);
            $guard = 0;
            while (isset($seen[mb_strtolower($text)]) && $guard < 8) {
                $text = $this->dayBlurb($facts, $weekdayLabel, (int) $i + $guard + 1, $sign);
                $guard++;
            }
            $seen[mb_strtolower($text)] = true;

            if (!isset($day['content']) || !is_array($day['content'])) {
                $day['content'] = [];
            }
            $day['content']['text'] = $text;
            $day['content']['theme'] = '';
            foreach (['love', 'career', 'money', 'health', 'overview', 'general', 'summary'] as $k) {
                unset($day['content'][$k]);
            }
            $day['content']['supporting_insights'] = [];
            $day['structured'] = $facts;
            // Personal weekly API ships English theme chips here; never leave them for the view.
            $day['focus_areas'] = [];
            if (isset($day['lucky']) && is_array($day['lucky'])) {
                $day['lucky'] = $this->luckyEs($day['lucky']);
            }
            $out[] = $day;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $day
     * @return array{planet_id:?string,house:?int,focus:string,kind:string,condition:?string,score:int}
     */
    private function extractDayFacts(array $day, string $sign): array
    {
        $scores = is_array($day['scores'] ?? null) ? $day['scores'] : [];
        $focus = $this->topFocus($scores);
        $score = (int) ($scores[$focus] ?? $scores['overall'] ?? 50);

        // Prefer pre-extracted structured facts (AstroService).
        if (isset($day['structured']) && is_array($day['structured'])) {
            $s = $day['structured'];
            $planetId = $this->normalizePlanetId((string) ($s['planet_id'] ?? ''));
            $house = isset($s['house']) && is_numeric($s['house']) ? (int) $s['house'] : null;
            $focusKey = $this->normalizeFocus((string) ($s['focus'] ?? $focus));
            $kind = (string) ($s['kind'] ?? 'score_led');
            $condition = isset($s['condition']) ? (string) $s['condition'] : null;
            if ($planetId !== null || $house !== null) {
                return [
                    'planet_id' => $planetId,
                    'house' => ($house !== null && $house >= 1 && $house <= 12) ? $house : null,
                    'focus' => $focusKey,
                    'kind' => $kind !== '' ? $kind : 'score_led',
                    'condition' => $condition,
                    'score' => $score,
                ];
            }
        }

        // Personalized weekly days have no English prose; planet/house come from transits + scores.
        $personal = $this->extractPersonalDayFacts($day, $focus, $score);
        if ($personal !== null) {
            return $personal;
        }

        $raw = $this->dayEnglishBlob($day);
        $parsed = $this->parseEnglishStructure($raw, $focus, $score);

        return $parsed;
    }

    /**
     * Structured facts from POST /api/v3/horoscope/weekly/personal day slices.
     * Uses transit planet IDs, optional house, score-led focus — never focus_areas English.
     *
     * @param array<string, mixed> $day
     * @return array{planet_id:?string,house:?int,focus:string,kind:string,condition:?string,score:int}|null
     */
    private function extractPersonalDayFacts(array $day, string $fallbackFocus, int $score): ?array
    {
        $hasPersonalShape = isset($day['transits_top'])
            || isset($day['day_context'])
            || (isset($day['focus_areas']) && is_array($day['focus_areas']) && !isset($day['content']['text']));
        if (!$hasPersonalShape) {
            return null;
        }

        // Prefer day scores (same as sign weekly). Theme chips only fill in if scores are missing.
        $focus = $fallbackFocus;
        $scores = is_array($day['scores'] ?? null) ? $day['scores'] : [];
        $hasScoreFocus = false;
        foreach (self::FOCUS_KEYS as $key) {
            if (isset($scores[$key]) && is_numeric($scores[$key])) {
                $hasScoreFocus = true;
                break;
            }
        }
        if (!$hasScoreFocus) {
            $focus = $this->focusFromPersonalAreas(
                is_array($day['focus_areas'] ?? null) ? $day['focus_areas'] : [],
                $fallbackFocus
            );
        }
        $planetId = null;
        $house = null;
        if (isset($day['house']) && is_numeric($day['house'])) {
            $house = (int) $day['house'];
        }

        $best = $this->pickPersonalTransit($day);
        if ($best !== null) {
            $planetId = $this->normalizePlanetId($this->transitPlanetToken($best));
            if ($house === null) {
                $house = $this->transitHouse($best);
            }
        }

        if ($house !== null && ($house < 1 || $house > 12)) {
            $house = null;
        }

        // Leave condition unset so personal transits never reuse "tu regente" sign-weekly templates.
        $kind = $planetId !== null ? 'planet_mention' : 'score_led';

        return [
            'planet_id' => $planetId,
            'house' => $house,
            'focus' => $focus,
            'kind' => $kind,
            'condition' => null,
            'score' => $score,
        ];
    }

    /**
     * Prefer a day-exact transit, then the highest-scoring transit_top / active window.
     *
     * @param array<string, mixed> $day
     * @return array<string, mixed>|null
     */
    private function pickPersonalTransit(array $day): ?array
    {
        $candidates = [];
        if (is_array($day['transits_top'] ?? null)) {
            foreach ($day['transits_top'] as $tr) {
                if (is_array($tr)) {
                    $candidates[] = $tr;
                }
            }
        }
        $windows = is_array($day['day_context']['active_windows'] ?? null)
            ? $day['day_context']['active_windows']
            : [];
        foreach ($windows as $win) {
            if (!is_array($win)) {
                continue;
            }
            $candidates[] = [
                'transit_planet' => ['key' => (string) ($win['transit_planet'] ?? '')],
                'natal_planet' => ['key' => (string) ($win['natal_point'] ?? '')],
                'aspect' => ['key' => (string) ($win['aspect_type'] ?? '')],
                'score' => 0,
                'exact_hits' => is_array($win['exact_hits'] ?? null) ? $win['exact_hits'] : [],
                'house' => $win['house'] ?? $win['natal_house'] ?? null,
            ];
        }
        if ($candidates === []) {
            return null;
        }

        usort($candidates, static function (array $a, array $b): int {
            $aExact = is_array($a['exact_hits'] ?? null) && $a['exact_hits'] !== [] ? 1 : 0;
            $bExact = is_array($b['exact_hits'] ?? null) && $b['exact_hits'] !== [] ? 1 : 0;
            if ($aExact !== $bExact) {
                return $bExact <=> $aExact;
            }
            $aScore = isset($a['score']) && is_numeric($a['score']) ? (float) $a['score'] : 0.0;
            $bScore = isset($b['score']) && is_numeric($b['score']) ? (float) $b['score'] : 0.0;

            return $bScore <=> $aScore;
        });

        return $candidates[0];
    }

    /**
     * @param array<string, mixed> $transit
     */
    private function transitPlanetToken(array $transit): string
    {
        $planet = $transit['transit_planet'] ?? null;
        if (is_array($planet)) {
            $key = (string) ($planet['key'] ?? $planet['label'] ?? '');
            if ($key !== '') {
                return $key;
            }
        }
        if (is_string($planet) && $planet !== '') {
            return $planet;
        }

        return (string) ($transit['planet'] ?? $transit['planet_id'] ?? '');
    }

    /**
     * @param array<string, mixed> $transit
     */
    private function transitHouse(array $transit): ?int
    {
        foreach (['house', 'natal_house', 'transit_house'] as $key) {
            if (isset($transit[$key]) && is_numeric($transit[$key])) {
                $house = (int) $transit[$key];
                if ($house >= 1 && $house <= 12) {
                    return $house;
                }
            }
        }
        $natal = $transit['natal_planet'] ?? null;
        if (is_array($natal) && isset($natal['house']) && is_numeric($natal['house'])) {
            $house = (int) $natal['house'];
            if ($house >= 1 && $house <= 12) {
                return $house;
            }
        }

        return null;
    }

    /**
     * Map personal theme chips to life-area focus IDs. Unknown chips are ignored.
     *
     * @param list<mixed> $areas
     */
    private function focusFromPersonalAreas(array $areas, string $fallbackFocus): string
    {
        $map = [
            'relationships & bonds' => 'love',
            'relationships' => 'love',
            'structure & career' => 'career',
            'mind & decisions' => 'career',
            'action & energy' => 'career',
            'resources & money' => 'money',
            'health & recovery' => 'health',
            'growth & opportunity' => 'career',
        ];
        foreach ($areas as $area) {
            if (!is_string($area)) {
                continue;
            }
            $key = mb_strtolower(trim($area));
            if (isset($map[$key])) {
                return $map[$key];
            }
        }

        return $this->normalizeFocus($fallbackFocus);
    }

    /**
     * Collect English source text only for ID extraction — never shown to users.
     *
     * @param array<string, mixed> $day
     */
    private function dayEnglishBlob(array $day): string
    {
        $bits = [];
        $content = is_array($day['content'] ?? null) ? $day['content'] : [];
        foreach (['text', 'overview', 'general', 'summary', 'love', 'career', 'money', 'health'] as $k) {
            if (!empty($content[$k]) && is_string($content[$k])) {
                $bits[] = $content[$k];
            }
        }
        if (is_array($content['supporting_insights'] ?? null)) {
            foreach ($content['supporting_insights'] as $line) {
                if (is_string($line) && $line !== '') {
                    $bits[] = $line;
                }
            }
        }
        if (is_array($day['score_factors'] ?? null)) {
            foreach ($day['score_factors'] as $factor) {
                if (!is_array($factor)) {
                    continue;
                }
                $reason = is_array($factor['reason'] ?? null) ? $factor['reason'] : [];
                foreach (['main', 'secondary'] as $rk) {
                    if (!empty($reason[$rk]) && is_string($reason[$rk])) {
                        $bits[] = $reason[$rk];
                    }
                }
            }
        }

        return implode(' ', $bits);
    }

    /**
     * @return array{planet_id:?string,house:?int,focus:string,kind:string,condition:?string,score:int}
     */
    private function parseEnglishStructure(string $raw, string $fallbackFocus, int $score): array
    {
        $planetId = null;
        $house = null;
        $focus = $fallbackFocus;
        $kind = 'score_led';
        $condition = null;

        if (preg_match(
            '/\b(?:Your ruler\s+)?([A-Za-z]+)\s+is in a\s+(supportive|challenging)\s+condition from the\s+(\d+)(?:st|nd|rd|th)\s+house,\s+shaping today\'?s\s+([a-z]+)\s+direction/i',
            $raw,
            $m
        )) {
            $planetId = $this->normalizePlanetId($m[1]);
            $condition = strtolower($m[2]);
            $house = (int) $m[3];
            $focus = $this->normalizeFocus($m[4]);
            $kind = $condition === 'supportive' ? 'ruler_support' : 'ruler_challenging';
        } elseif (preg_match(
            '/\b([A-Za-z]+)\s+activating your\s+(\d+)(?:st|nd|rd|th)\s+house\s+prioritizes/i',
            $raw,
            $m
        )) {
            $planetId = $this->normalizePlanetId($m[1]);
            $house = (int) $m[2];
            $kind = 'planet_activate';
            if (preg_match('/\bCenter your decisions on\s+([a-z]+)\b/i', $raw, $fm)) {
                $focus = $this->normalizeFocus($fm[1]);
            }
        } elseif (preg_match('/\bCenter your decisions on\s+([a-z]+)\b/i', $raw, $fm)) {
            $focus = $this->normalizeFocus($fm[1]);
            $kind = 'focus_led';
        }

        // Aspect / freeform lines: grab first known planet if we still lack one.
        if ($planetId === null && preg_match(
            '/\b(Sun|Moon|Mercury|Venus|Mars|Jupiter|Saturn|Uranus|Neptune|Pluto)\b/i',
            $raw,
            $pm
        )) {
            $planetId = $this->normalizePlanetId($pm[1]);
            if ($kind === 'score_led') {
                $kind = 'planet_mention';
            }
        }

        if ($house === null && preg_match('/\b(\d+)(?:st|nd|rd|th)\s+house\b/i', $raw, $hm)) {
            $house = (int) $hm[1];
        }

        if ($house !== null && ($house < 1 || $house > 12)) {
            $house = null;
        }

        return [
            'planet_id' => $planetId,
            'house' => $house,
            'focus' => $focus,
            'kind' => $kind,
            'condition' => $condition,
            'score' => $score,
        ];
    }

    /**
     * @param array{planet_id:?string,house:?int,focus:string,kind:string,condition:?string,score:int} $facts
     */
    private function dayBlurb(array $facts, string $weekdayLabel, int $variant, string $sign): string
    {
        $planet = $facts['planet_id'] !== null
            ? PlanetMeanings::bodyName($facts['planet_id'], 'es')
            : null;
        $house = $facts['house'];
        $focusKey = $facts['focus'];
        $focus = $this->focusBare($focusKey); // "trabajo", "dinero", "vínculos", …
        $focusA = $this->focusA($focusKey);
        $focusDe = $this->focusDe($focusKey);
        $focusEn = $this->focusEn($focusKey);
        $houseFocus = $house !== null ? $this->houseFocusEs($house) : null;
        $signName = PlanetMeanings::signName($sign !== '' ? $sign : 'aries', 'es');
        $toneRaw = rtrim($this->scoreTone($facts['score']), ". \t");
        $tone = $this->lcfirstEs($toneRaw);
        $toneSent = $this->sentenceCaseEs($toneRaw);
        $dayHint = $weekdayLabel !== '' ? $weekdayLabel . ': ' : '';

        $variants = [];

        if ($planet !== null && $house !== null) {
            if ($facts['kind'] === 'ruler_challenging' || $facts['condition'] === 'challenging') {
                $variants = [
                    "{$dayHint}{$planet} desde la casa {$house} pide cuidado con {$focus}. En {$signName}, conviene ir paso a paso y no forzar.",
                    "{$dayHint}tu regente {$planet} (casa {$house}) tensiona {$focus}. Elegí un gesto concreto y soltá el resto.",
                    "Casa {$house} en juego: {$planet} complica un poco {$focus}. {$toneSent}: priorizá lo esencial.",
                    "Para {$signName}, {$focus} pide paciencia hoy. {$planet} desde la casa {$house} no premia el apuro.",
                    "{$dayHint}menos drama con {$focus}. {$planet} en la casa {$house} acompaña si bajás la intensidad.",
                    "Un solo foco: {$focus}. {$planet} (casa {$house}) trabaja mejor con calma operativa.",
                ];
            } elseif ($facts['kind'] === 'ruler_support' || $facts['condition'] === 'supportive') {
                $variants = [
                    "{$dayHint}{$planet} desde la casa {$house} sostiene {$focus}. Buen día para un avance chico y firme.",
                    "{$dayHint}tu regente {$planet} (casa {$house}) acompaña {$focus}. Aprovechá sin inflar expectativas.",
                    "Casa {$house} a favor: {$planet} da aire {$focusA}. {$toneSent}.",
                    "Para {$signName}, {$focus} responde si movés una ficha clara. {$planet} desde la casa {$house} hace de sostén.",
                    "{$dayHint}ordená {$focus} con pies en la tierra. {$planet} en apoyo (casa {$house}) premia la constancia.",
                    "{$planet} desde la casa {$house} marca el eje {$focusDe}. Cerrá el día con un gesto concreto.",
                ];
            } else {
                $variants = [
                    "{$dayHint}{$planet} en tu casa {$house} pone el acento {$focusEn}. {$toneSent}.",
                    "{$dayHint}el cielo pide atención {$focusA} (casa {$house} / {$planet}). Para {$signName}, un paso basta.",
                    "Casa {$house} activa: {$focus}. {$planet} acompaña si priorizás lo esencial.",
                    "Para {$signName}, el mensaje es {$focus}. {$planet} desde la casa {$house} marca el tono.",
                    "{$focus}: ese es el acento de {$planet} en la casa {$house}. Avanzá sin teatro.",
                    "{$dayHint}{$planet} (casa {$house}) invita a mirar {$focus} con honestidad práctica.",
                ];
            }
            if ($houseFocus !== null) {
                $variants[] = "{$dayHint}casa {$house} — {$houseFocus}. {$planet} acompaña el foco {$focusEn}.";
            }
        } elseif ($planet !== null) {
            $variants = [
                "{$dayHint}{$planet} marca el clima {$focusDe}. {$toneSent}.",
                "{$dayHint}con {$planet} en juego, {$signName} gana si ordena {$focus} sin apuro.",
                "Hoy {$planet} pide foco {$focusEn}. Un gesto concreto alcanza.",
                "Para {$signName}, {$focus} es el tablero. {$planet} sugiere constancia, no ruido.",
                "{$dayHint}dejá que {$planet} oriente {$focus}: menos teoría, más vínculo real.",
                "{$planet} acompaña {$focus} si elegís una sola prioridad y la sostenés.",
            ];
        } elseif ($house !== null) {
            $hf = $houseFocus ?? $focus;
            $variants = [
                "{$dayHint}la casa {$house} pone el foco en {$hf}. {$toneSent}.",
                "{$dayHint}casa {$house} en juego: atendé {$focus} con calma.",
                "Para {$signName}, la casa {$house} pide presencia {$focusEn}.",
                "Hoy el acento está en la casa {$house} — {$hf}.",
                "{$dayHint}ordená el día desde la casa {$house}: {$focus} primero.",
                "Un solo tablero: casa {$house}. Priorizá {$focus} y soltá lo demás.",
            ];
        } else {
            $variants = [
                "{$dayHint}el pulso del día apunta {$focusA}. {$toneSent}.",
                "{$dayHint}para {$signName}, conviene cuidar {$focus} sin dramatizar.",
                "Hoy gana quien ordena {$focus} con un paso concreto.",
                "{$focus} pide presencia. Menos mil tareas a la vez, más intención.",
                "{$dayHint}bajá la intensidad y sostené {$focus} con calma rioplatense.",
                "Elegí una prioridad {$focusEn} y dejá el resto para después.",
            ];
        }

        $text = $variants[$variant % count($variants)];
        return $this->sentenceCaseEs(trim(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }

    /**
     * @param array<string, mixed> $scores
     * @param list<mixed> $days
     */
    private function authorPanorama(string $sign, array $scores, array $days): string
    {
        $signName = PlanetMeanings::signName($sign !== '' ? $sign : 'aries', 'es');
        $ranked = $this->rankedFocuses($scores);
        $top = $ranked[0] ?? 'love';
        $second = $ranked[1] ?? 'health';
        $topLabel = $this->focusWithArticle($top);
        $secondLabel = $this->focusWithArticle($second);
        $overall = (int) ($scores['overall'] ?? 50);
        $tone = $this->lcfirstEs(rtrim($this->scoreTone($overall), ". \t"));

        $planet = null;
        $house = null;
        foreach ($days as $day) {
            if (!is_array($day)) {
                continue;
            }
            $facts = is_array($day['structured'] ?? null)
                ? $day['structured']
                : $this->extractDayFacts($day, $sign);
            if (!empty($facts['planet_id'])) {
                $planet = PlanetMeanings::bodyName((string) $facts['planet_id'], 'es');
            }
            if (!empty($facts['house'])) {
                $house = (int) $facts['house'];
            }
            if ($planet !== null && $house !== null) {
                break;
            }
        }

        if ($planet !== null && $house !== null) {
            return 'Esta semana ' . $signName . ' se mueve con acento en '
                . SpanishConjunction::joinY($topLabel, $secondLabel) . '. '
                . "{$planet} desde la casa {$house} marca el tono — {$tone}. "
                . 'Avanzá con gestos concretos, sin comprar humo.';
        }
        if ($planet !== null) {
            return "Esta semana {$signName} mira de frente {$topLabel}, con {$secondLabel} de contrapeso. "
                . "{$planet} acompaña si priorizás lo esencial — {$tone}.";
        }

        return "Esta semana {$signName} tiene el pulso en {$topLabel}, con {$secondLabel} cerca. "
            . ucfirst($tone) . '. Elegí un foco por día y sostenelo con calma.';
    }

    /**
     * @param array<string, mixed> $scores
     * @param list<mixed> $days
     * @return list<string>
     */
    private function insightsEs(string $sign, array $scores, array $days): array
    {
        $signName = PlanetMeanings::signName($sign !== '' ? $sign : 'aries', 'es');
        $ranked = $this->rankedFocuses($scores);
        $out = [];
        $templates = [
            'love' => [
                'En vínculos, menos ensayo y más presencia: una conversación honesta ordena la semana.',
                'Para ' . $signName . ', el amor responde a gestos chicos y constantes, no a discursos largos.',
            ],
            'career' => [
                'En el trabajo, un avance visible vale más que diez planes perfectos.',
                'Ordená la agenda laboral: una prioridad clara y seguimiento sin teatro.',
            ],
            'money' => [
                'Con el dinero, mirá números reales antes de decir que sí. Claridad primero.',
                'Administrá con pies en la tierra: un ajuste chico hoy evita un nudo después.',
            ],
            'health' => [
                'Cuerpo primero: sueño, agua y una pausa real estabilizan el ánimo.',
                'Bajá estímulos cuando sube la tensión — descanso corto, mejor que forzar.',
            ],
        ];
        foreach ($ranked as $i => $focus) {
            $pool = $templates[$focus] ?? $templates['health'];
            $out[] = $pool[$i % count($pool)];
            if (count($out) >= 3) {
                break;
            }
        }
        while (count($out) < 3) {
            $out[] = 'Elegí una acción que refleje tus prioridades reales, no la urgencia del momento.';
        }

        return array_slice($out, 0, 3);
    }

    /**
     * @param list<mixed> $keywords
     * @param array<string, mixed> $scores
     * @return list<string>
     */
    private function keywordsEs(array $keywords, array $scores): array
    {
        $map = $this->keywordMap();
        $out = [];
        $seen = [];
        foreach ($keywords as $kw) {
            if (!is_string($kw)) {
                continue;
            }
            $key = mb_strtolower(trim($kw));
            if ($key === '' || !isset($map[$key])) {
                // Unknown English theme → drop (never paste).
                continue;
            }
            $es = $map[$key];
            $norm = mb_strtolower($es);
            if (isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $out[] = $es;
            if (count($out) >= 6) {
                break;
            }
        }
        if ($out === []) {
            foreach ($this->rankedFocuses($scores) as $focus) {
                $label = match ($focus) {
                    'love' => 'Vínculos',
                    'career' => 'Trabajo',
                    'money' => 'Recursos',
                    default => 'Ritmo',
                };
                $norm = mb_strtolower($label);
                if (!isset($seen[$norm])) {
                    $seen[$norm] = true;
                    $out[] = $label;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $scores
     */
    private function themeEs(string $rawTheme, array $scores): string
    {
        $key = mb_strtolower(trim($rawTheme));
        $map = $this->keywordMap();
        if ($key !== '' && isset($map[$key])) {
            return $map[$key];
        }
        $top = $this->rankedFocuses($scores)[0] ?? 'health';

        return match ($top) {
            'love' => 'Vínculos',
            'career' => 'Trabajo',
            'money' => 'Recursos',
            default => 'Ritmo y cuerpo',
        };
    }

    /**
     * @param list<mixed> $areas
     * @param array<string, mixed> $scores
     * @return list<string>
     */
    private function authorFocusAreas(array $areas, string $sign, array $scores): array
    {
        // Ignore English focus strings from the API; author from scores.
        return array_slice($this->insightsEs($sign, $scores, []), 0, 3);
    }

    /**
     * @param array<string, mixed> $lucky
     * @return array<string, mixed>
     */
    private function luckyEs(array $lucky): array
    {
        if (isset($lucky['color'])) {
            if (is_string($lucky['color'])) {
                $lucky['color'] = $this->colorEs($lucky['color']);
            } elseif (is_array($lucky['color'])) {
                $label = (string) ($lucky['color']['label'] ?? $lucky['color']['key'] ?? '');
                if ($label === '') {
                    $label = implode(', ', array_map('strval', $lucky['color']));
                }
                $lucky['color'] = $this->colorEs($label);
            }
        }
        if (isset($lucky['time']) && is_string($lucky['time'])) {
            $lucky['time'] = $this->timeWindowEs($lucky['time']);
        }
        if (isset($lucky['time_window']) && is_array($lucky['time_window'])) {
            $display = (string) ($lucky['time_window']['display'] ?? '');
            if ($display !== '') {
                $lucky['time'] = $this->timeWindowEs($display);
            }
        }

        return $lucky;
    }

    private function timeWindowEs(string $time): string
    {
        $time = trim($time);
        $time = preg_replace('/\b(\d{1,2})\s*am\b/i', '$1 h', $time) ?? $time;
        $time = preg_replace_callback('/\b(\d{1,2})\s*pm\b/i', static function (array $m): string {
            $h = (int) $m[1];
            if ($h < 12) {
                $h += 12;
            }
            return $h . ' h';
        }, $time) ?? $time;
        $time = str_ireplace([' - ', ' to '], ' a ', $time);

        return $time;
    }

    private function colorEs(string $color): string
    {
        $parts = preg_split('/\s*,\s*/', $color) ?: [$color];
        $map = [
            'red' => 'rojo', 'blue' => 'azul', 'green' => 'verde', 'yellow' => 'amarillo',
            'orange' => 'naranja', 'purple' => 'violeta', 'violet' => 'violeta', 'pink' => 'rosa',
            'gold' => 'dorado', 'silver' => 'plateado', 'white' => 'blanco', 'black' => 'negro',
            'brown' => 'marrón', 'beige' => 'beige', 'turquoise' => 'turquesa', 'indigo' => 'índigo',
        ];
        $out = [];
        $seen = [];
        foreach ($parts as $part) {
            $raw = trim((string) $part);
            if ($raw === '') {
                continue;
            }
            $key = mb_strtolower($raw);
            $es = $map[$key] ?? null;
            if ($es === null) {
                // Drop unknown English color labels rather than pasting them.
                continue;
            }
            if (isset($seen[$es])) {
                continue;
            }
            $seen[$es] = true;
            $out[] = $es;
        }

        return $out !== [] ? implode(', ', $out) : 'dorado';
    }

    /**
     * @param array<string, mixed> $scores
     */
    private function topFocus(array $scores): string
    {
        return $this->rankedFocuses($scores)[0] ?? 'health';
    }

    /**
     * @param array<string, mixed> $scores
     * @return list<string>
     */
    private function rankedFocuses(array $scores): array
    {
        $pairs = [];
        foreach (self::FOCUS_KEYS as $key) {
            $pairs[$key] = isset($scores[$key]) && is_numeric($scores[$key])
                ? (float) $scores[$key]
                : 0.0;
        }
        arsort($pairs, SORT_NUMERIC);

        return array_keys($pairs);
    }

    private function normalizeFocus(string $raw): string
    {
        $key = mb_strtolower(trim($raw));
        $map = [
            'love' => 'love',
            'career' => 'career',
            'work' => 'career',
            'money' => 'money',
            'finances' => 'money',
            'health' => 'health',
            'amor' => 'love',
            'carrera' => 'career',
            'trabajo' => 'career',
            'dinero' => 'money',
            'salud' => 'health',
        ];

        return $map[$key] ?? 'health';
    }

    /** Bare focus noun phrase for clean preposition attachment (en/con/de). */
    private function focusBare(string $focus): string
    {
        return match ($this->normalizeFocus($focus)) {
            'love' => 'vínculos',
            'career' => 'trabajo',
            'money' => 'dinero',
            default => 'cuerpo y ritmo',
        };
    }

    private function focusWithArticle(string $focus): string
    {
        return match ($this->normalizeFocus($focus)) {
            'love' => 'los vínculos',
            'career' => 'el trabajo',
            'money' => 'el dinero',
            default => 'el cuerpo y el ritmo',
        };
    }

    /** "al trabajo" / "a los vínculos" / "al dinero" / "a cuerpo y ritmo" */
    private function focusA(string $focus): string
    {
        return match ($this->normalizeFocus($focus)) {
            'love' => 'a los vínculos',
            'career' => 'al trabajo',
            'money' => 'al dinero',
            default => 'a cuerpo y ritmo',
        };
    }

    private function focusDe(string $focus): string
    {
        return match ($this->normalizeFocus($focus)) {
            'love' => 'de los vínculos',
            'career' => 'del trabajo',
            'money' => 'del dinero',
            default => 'de cuerpo y ritmo',
        };
    }

    private function focusEn(string $focus): string
    {
        return match ($this->normalizeFocus($focus)) {
            'love' => 'en los vínculos',
            'career' => 'en el trabajo',
            'money' => 'en el dinero',
            default => 'en cuerpo y ritmo',
        };
    }

    private function lcfirstEs(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return $text;
        }

        return mb_strtolower(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private function houseFocusEs(int $house): string
    {
        return match ($house) {
            1 => 'la imagen personal y cómo te mostrás',
            2 => 'los recursos y lo que valorás',
            3 => 'la comunicación cercana',
            4 => 'el hogar y la base emocional',
            5 => 'el juego, el deseo y lo creativo',
            6 => 'la rutina diaria y el cuidado del cuerpo',
            7 => 'los vínculos de a dos',
            8 => 'lo compartido y las decisiones de fondo',
            9 => 'el sentido, el estudio y la mirada amplia',
            10 => 'la proyección pública y el oficio',
            11 => 'los grupos, aliados y horizontes',
            12 => 'el silencio, el descanso y lo invisible',
            default => 'el clima del día',
        };
    }

    private function scoreTone(int $score): string
    {
        if ($score >= 70) {
            return 'Hay viento a favor: usalo con criterio.';
        }
        if ($score >= 55) {
            return 'El día se presta si mantenés el foco.';
        }
        if ($score >= 40) {
            return 'Ritmo mixto: mejor calidad que cantidad.';
        }

        return 'Semáforo en amarillo: suavizá expectativas y cuidá la energía.';
    }

    private function normalizePlanetId(string $raw): ?string
    {
        $key = mb_strtolower(trim($raw));
        $map = [
            'sun' => 'sun', 'sol' => 'sun',
            'moon' => 'moon', 'luna' => 'moon',
            'mercury' => 'mercury', 'mercurio' => 'mercury',
            'venus' => 'venus',
            'mars' => 'mars', 'marte' => 'mars',
            'jupiter' => 'jupiter', 'júpiter' => 'jupiter',
            'saturn' => 'saturn', 'saturno' => 'saturn',
            'uranus' => 'uranus', 'urano' => 'uranus',
            'neptune' => 'neptune', 'neptuno' => 'neptune',
            'pluto' => 'pluto', 'plutón' => 'pluto', 'pluton' => 'pluto',
        ];

        return $map[$key] ?? null;
    }

    private function weekdayEs(string $weekday): string
    {
        $map = [
            'monday' => 'Lunes', 'lunes' => 'Lunes',
            'tuesday' => 'Martes', 'martes' => 'Martes',
            'wednesday' => 'Miércoles', 'miércoles' => 'Miércoles', 'miercoles' => 'Miércoles',
            'thursday' => 'Jueves', 'jueves' => 'Jueves',
            'friday' => 'Viernes', 'viernes' => 'Viernes',
            'saturday' => 'Sábado', 'sábado' => 'Sábado', 'sabado' => 'Sábado',
            'sunday' => 'Domingo', 'domingo' => 'Domingo',
        ];
        $key = mb_strtolower(trim($weekday));

        return $map[$key] ?? $weekday;
    }

    private function sentenceCaseEs(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return $text;
        }
        $first = mb_substr($text, 0, 1);
        $rest = mb_substr($text, 1);

        return mb_strtoupper($first) . $rest;
    }

    /**
     * Deterministic keyword codes only — unknown English is dropped by callers.
     *
     * @return array<string, string>
     */
    private function keywordMap(): array
    {
        return [
            'adaptability' => 'Adaptabilidad',
            'adventure' => 'Aventura',
            'ambition' => 'Ambición',
            'analysis' => 'Análisis',
            'balance' => 'Equilibrio',
            'boldness' => 'Audacia',
            'boundaries' => 'Límites',
            'clarity' => 'Claridad',
            'communication' => 'Comunicación',
            'compassion' => 'Compasión',
            'confidence' => 'Confianza',
            'connection' => 'Conexión',
            'courage' => 'Coraje',
            'creativity' => 'Creatividad',
            'curiosity' => 'Curiosidad',
            'detail' => 'Detalle',
            'discipline' => 'Disciplina',
            'emotion' => 'Emoción',
            'energy' => 'Energía',
            'execution' => 'Ejecución',
            'focus' => 'Enfoque',
            'freedom' => 'Libertad',
            'growth' => 'Crecimiento',
            'harmony' => 'Armonía',
            'healing' => 'Sanación',
            'humanity' => 'Humanidad',
            'imagination' => 'Imaginación',
            'initiative' => 'Iniciativa',
            'innovation' => 'Innovación',
            'intensity' => 'Intensidad',
            'intuition' => 'Intuición',
            'leadership' => 'Liderazgo',
            'meaning' => 'Sentido',
            'momentum' => 'Impulso',
            'mystery' => 'Misterio',
            'nurturing' => 'Crianza',
            'openness' => 'Apertura',
            'optimism' => 'Optimismo',
            'pacing' => 'Ritmo',
            'patience' => 'Paciencia',
            'perspective' => 'Perspectiva',
            'philosophy' => 'Filosofía',
            'planning' => 'Planificación',
            'practicality' => 'Practicidad',
            'presence' => 'Presencia',
            'realignment' => 'Reajuste',
            'relationship' => 'Relación',
            'reliability' => 'Constancia',
            'responsibility' => 'Responsabilidad',
            'sense' => 'Sentido',
            'sensuality' => 'Sensualidad',
            'service' => 'Servicio',
            'spirituality' => 'Espiritualidad',
            'stability' => 'Estabilidad',
            'stewardship' => 'Administración',
            'structure' => 'Estructura',
            'transformation' => 'Transformación',
            'warmth' => 'Calidez',
            'routine' => 'Rutina',
            'routines' => 'Rutinas',
            'rest' => 'Descanso',
            'regulation' => 'Regulación',
            'recovery' => 'Recuperación',
            'renewal' => 'Renovación',
            'movement' => 'Movimiento',
            'sleep' => 'Sueño',
        ];
    }
}
