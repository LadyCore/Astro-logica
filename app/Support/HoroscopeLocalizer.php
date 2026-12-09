<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Localizes daily/weekly horoscope payloads for UI locale.
 * Provider supports en/fr/it/hi/ar — Spanish is translated from English.
 */
final class HoroscopeLocalizer
{
    public function __construct(
        private readonly TextTranslator $translator = new TextTranslator(),
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function localize(array $data, string $locale): array
    {
        $locale = I18n::normalize($locale);
        if ($locale !== 'es') {
            return $data;
        }

        // Weekly (sign or personal): author Spanish from planet/house/focus/score — never paste API English.
        if ($this->isWeeklyPayload($data)) {
            return (new WeeklySpanishAuthor())->author($data);
        }

        if (isset($data['content']) && is_array($data['content'])) {
            $data['content'] = $this->localizeContent($data['content']);
        }
        if (isset($data['lucky']) && is_array($data['lucky'])) {
            $data['lucky'] = $this->localizeLucky($data['lucky']);
        }
        if (isset($data['days']) && is_array($data['days'])) {
            $data['days'] = $this->localizeDays($data['days']);
        }
        if (isset($data['personal']) && is_array($data['personal'])) {
            $personal = $data['personal'];
            if (isset($personal['days']) && is_array($personal['days'])) {
                $personal['days'] = $this->localizeDays($personal['days']);
            }
            if (isset($personal['focus_areas']) && is_array($personal['focus_areas'])) {
                $personal['focus_areas'] = array_values(array_map(
                    fn ($line) => is_string($line) ? $this->toSpanish($line) : $line,
                    $personal['focus_areas']
                ));
            }
            $data['personal'] = $personal;
        }

        // Keep the element-lens framing once (panorama / first day); day cards open with day-specific copy.
        $data = $this->dedupeSkyLensOpeners($data);
        // Collapse FreeAstroAPI skeleton + rotate openings so Mon≠Sat / Tue≠Thu clones.
        return $this->diversifyDayCardCopy($data);
    }

    /**
     * Weekly-by-sign and weekly-personal payloads carry day cards; those must not rely on EN→ES paste.
     *
     * @param array<string, mixed> $data
     */
    private function isWeeklyPayload(array $data): bool
    {
        if (isset($data['days']) && is_array($data['days']) && $data['days'] !== []) {
            return true;
        }
        if (
            isset($data['personal']) && is_array($data['personal'])
            && isset($data['personal']['days']) && is_array($data['personal']['days'])
            && $data['personal']['days'] !== []
        ) {
            return true;
        }
        if (isset($data['period']) && is_array($data['period'])) {
            return true;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    private function localizeContent(array $content): array
    {
        foreach (['text', 'overview', 'general', 'summary', 'weekly_summary', 'theme', 'love', 'career', 'money', 'health'] as $key) {
            if (isset($content[$key]) && is_string($content[$key]) && trim($content[$key]) !== '') {
                $content[$key] = $this->toSpanish((string) $content[$key]);
            }
        }

        if (isset($content['keywords']) && is_array($content['keywords'])) {
            $content['keywords'] = array_values(array_map(
                fn ($kw) => is_string($kw) ? $this->keywordEs($kw) : $kw,
                $content['keywords']
            ));
        }

        if (isset($content['supporting_insights']) && is_array($content['supporting_insights'])) {
            $content['supporting_insights'] = array_values(array_map(
                fn ($line) => is_string($line) ? $this->toSpanish($line) : $line,
                $content['supporting_insights']
            ));
        }

        // Theme dictionary polish for short labels.
        if (isset($content['theme']) && is_string($content['theme'])) {
            $content['theme'] = $this->themeEs($content['theme']);
        }

        return $content;
    }

    /**
     * @param array<string, mixed> $lucky
     * @return array<string, mixed>
     */
    private function localizeLucky(array $lucky): array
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
            $lucky['time'] = $this->toSpanish((string) $lucky['time']);
        }
        if (isset($lucky['time_window']) && is_array($lucky['time_window'])) {
            $display = (string) ($lucky['time_window']['display'] ?? '');
            if ($display !== '') {
                $lucky['time'] = $this->toSpanish($display);
            }
        }
        return $lucky;
    }

    /**
     * @param list<mixed> $days
     * @return list<mixed>
     */
    private function localizeDays(array $days): array
    {
        $out = [];
        foreach ($days as $day) {
            if (!is_array($day)) {
                $out[] = $day;
                continue;
            }
            if (isset($day['content']) && is_array($day['content'])) {
                $day['content'] = $this->localizeContent($day['content']);
            }
            if (isset($day['lucky']) && is_array($day['lucky'])) {
                $day['lucky'] = $this->localizeLucky($day['lucky']);
            }
            if (isset($day['focus_areas']) && is_array($day['focus_areas'])) {
                $day['focus_areas'] = array_values(array_map(
                    fn ($line) => is_string($line) ? $this->toSpanish($line) : $line,
                    $day['focus_areas']
                ));
            }
            if (isset($day['weekday']) && is_string($day['weekday'])) {
                $day['weekday_label'] = $this->weekdayEs((string) $day['weekday']);
            }
            $out[] = $day;
        }

        return $out;
    }

    /**
     * Drop repeated "Con la Luna… capta el cielo… lente de X" openers from day cards.
     * Keep it once on the weekly panorama, or on the first day if the panorama lacks it.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function dedupeSkyLensOpeners(array $data): array
    {
        $pattern = $this->skyLensOpenerPatternEs();
        $content = is_array($data['content'] ?? null) ? $data['content'] : [];
        $panorama = trim((string) (
            $content['weekly_summary']
            ?? $content['text']
            ?? $content['overview']
            ?? ''
        ));
        $panoramaHas = $panorama !== '' && (bool) preg_match($pattern, $panorama);

        $dayBuckets = [];
        if (isset($data['days']) && is_array($data['days'])) {
            $dayBuckets[] = 'days';
        }
        if (isset($data['personal']) && is_array($data['personal']) && isset($data['personal']['days']) && is_array($data['personal']['days'])) {
            $dayBuckets[] = 'personal.days';
        }

        foreach ($dayBuckets as $bucket) {
            $keptOnDay = false;
            if ($bucket === 'days') {
                $days = &$data['days'];
            } else {
                $days = &$data['personal']['days'];
            }
            foreach ($days as $i => $day) {
                if (!is_array($day) || !isset($day['content']) || !is_array($day['content'])) {
                    continue;
                }
                foreach (['text', 'overview', 'general', 'summary'] as $key) {
                    if (!isset($day['content'][$key]) || !is_string($day['content'][$key])) {
                        continue;
                    }
                    $text = trim($day['content'][$key]);
                    if ($text === '' || !preg_match($pattern, $text)) {
                        continue;
                    }
                    if ($panoramaHas || $keptOnDay) {
                        $stripped = trim((string) (preg_replace($pattern, '', $text) ?? $text));
                        if ($stripped !== '') {
                            $day['content'][$key] = $stripped;
                        }
                    } else {
                        $keptOnDay = true;
                    }
                }
                $days[$i] = $day;
            }
            unset($days);
        }

        return $data;
    }

    private function skyLensOpenerPatternEs(): string
    {
        return '/^Con la Luna en\s+[^.]+?\)\s*,\s*[A-Za-záéíóúÁÉÍÓÚüÜñÑ]+\s+capta el cielo del día a través de una lente de\s+(?:tierra|fuego|aire|agua)\.\s*/iu';
    }

    /**
     * Rewrite repetitive FreeAstroAPI day skeletons into short, varied Spanish blurbs.
     * Collapses duplicated method sentences and rotates openings when two days would match.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function diversifyDayCardCopy(array $data): array
    {
        $buckets = [];
        if (isset($data['days']) && is_array($data['days'])) {
            $buckets[] = 'days';
        }
        if (
            isset($data['personal']) && is_array($data['personal'])
            && isset($data['personal']['days']) && is_array($data['personal']['days'])
        ) {
            $buckets[] = 'personal.days';
        }

        foreach ($buckets as $bucket) {
            if ($bucket === 'days') {
                $days = &$data['days'];
            } else {
                $days = &$data['personal']['days'];
            }

            /** @var array<string, int> $seenFingerprints */
            $seenFingerprints = [];
            /** @var array<string, int> $templateOccurrence */
            $templateOccurrence = [];

            foreach ($days as $i => $day) {
                if (!is_array($day) || !isset($day['content']) || !is_array($day['content'])) {
                    continue;
                }
                $text = trim((string) ($day['content']['text'] ?? ''));
                if ($text === '') {
                    continue;
                }

                $weekday = (string) ($day['weekday_label'] ?? $day['weekday'] ?? '');
                $parsed = $this->parseDailySkeletonEs($text);
                if ($parsed === null) {
                    // Insight-only lines: translate residual EN themes, then avoid near-clones.
                    $text = $this->themeLexiconEs($text);
                    $coreFp = $this->insightCoreFingerprint($text);
                    $occurrence = $templateOccurrence['insight|' . $coreFp] ?? 0;
                    if ($occurrence > 0 || isset($seenFingerprints[$coreFp])) {
                        $text = $this->diversifyInsightLine(
                            $text,
                            max($occurrence, $seenFingerprints[$coreFp] ?? 0),
                            $weekday,
                            (int) $i
                        );
                    }
                    $templateOccurrence['insight|' . $coreFp] = $occurrence + 1;
                    $seenFingerprints[$this->insightCoreFingerprint($text)] = ($seenFingerprints[$this->insightCoreFingerprint($text)] ?? 0) + 1;
                    $seenFingerprints[mb_strtolower($text)] = 1;
                    $day['content']['text'] = $text;
                    $days[$i] = $day;
                    continue;
                }

                $parsed = $this->localizeSkeletonFields($parsed);
                $skelKey = $parsed['kind'] . '|' . $parsed['domain'] . '|' . $parsed['method'] . '|' . $parsed['priority'];
                $occurrence = $templateOccurrence[$skelKey] ?? 0;
                $templateOccurrence[$skelKey] = $occurrence + 1;
                // Mix weekday index so openings vary even across different domains.
                $variant = $occurrence + (int) $i;

                $rewritten = $this->renderDailySkeletonVariant($parsed, $variant, $weekday, (int) $i);
                // If another day already used this exact blurb, bump variant.
                $guard = 0;
                while (isset($seenFingerprints[mb_strtolower($rewritten)]) && $guard < 6) {
                    $variant++;
                    $rewritten = $this->renderDailySkeletonVariant($parsed, $variant, $weekday, (int) $i);
                    $guard++;
                }
                $seenFingerprints[mb_strtolower($rewritten)] = 1;
                $day['content']['text'] = $rewritten;
                $days[$i] = $day;
            }
            unset($days);
        }

        return $data;
    }

    /**
     * @return array{kind:string,planet:string,house:string,domain:string,method:string,sign:string,priority:string}|null
     */
    private function parseDailySkeletonEs(string $text): ?array
    {
        $text = trim($text);
        // Opener may still sit on the first day after dedupe; ignore it for skeleton matching.
        $text = trim((string) (preg_replace($this->skyLensOpenerPatternEs(), '', $text) ?? $text));
        // Ruler supportive + method + center decisions (often 3 redundant sentences).
        if (preg_match(
            '/^Tu regente\s+(\p{L}+)\s+está en una condición de apoyo desde la casa\s+(\d+),\s+marcando la dirección de\s+(\p{L}+)\s+de hoy\.\s*Para\s+(\p{L}+),\s+esto funciona mejor a través de\s+([^.]+)\.\s*Centrá tus decisiones en\s+(\p{L}+)\s+y usá\s+([^.]+)\s+para convertir el impulso en resultados concretos\.?$/iu',
            $text,
            $m
        )) {
            return [
                'kind' => 'ruler_support',
                'planet' => $m[1],
                'house' => $m[2],
                'domain' => $m[3],
                'sign' => $m[4],
                'method' => trim($m[5]),
                'priority' => '',
            ];
        }

        // Activating house + method + center decisions.
        if (preg_match(
            '/^(\p{L}+)\s+activando tu casa\s+(\d+)\s+prioriza\s+(.+?)\.\s*Para\s+(\p{L}+),\s+esto funciona mejor a través de\s+([^.]+)\.\s*Centrá tus decisiones en\s+(\p{L}+)\s+y usá\s+([^.]+)\s+para convertir el impulso en resultados concretos\.?$/iu',
            $text,
            $m
        )) {
            return [
                'kind' => 'planet_activate',
                'planet' => $m[1],
                'house' => $m[2],
                'priority' => trim($m[3]),
                'sign' => $m[4],
                'method' => trim($m[5]),
                'domain' => $m[6],
            ];
        }

        // Partial skeletons (after opener strip, without the closing center sentence).
        if (preg_match(
            '/^Tu regente\s+(\p{L}+)\s+está en una condición de apoyo desde la casa\s+(\d+),\s+marcando la dirección de\s+(\p{L}+)\s+de hoy\.\s*Para\s+(\p{L}+),\s+esto funciona mejor a través de\s+([^.]+)\.?$/iu',
            $text,
            $m
        )) {
            return [
                'kind' => 'ruler_support',
                'planet' => $m[1],
                'house' => $m[2],
                'domain' => $m[3],
                'sign' => $m[4],
                'method' => trim($m[5]),
                'priority' => '',
            ];
        }

        if (preg_match(
            '/^(\p{L}+)\s+activando tu casa\s+(\d+)\s+prioriza\s+(.+?)\.\s*Para\s+(\p{L}+),\s+esto funciona mejor a través de\s+([^.]+)\.?$/iu',
            $text,
            $m
        )) {
            return [
                'kind' => 'planet_activate',
                'planet' => $m[1],
                'house' => $m[2],
                'priority' => trim($m[3]),
                'sign' => $m[4],
                'method' => trim($m[5]),
                'domain' => '',
            ];
        }

        return null;
    }

    /**
     * @param array{kind:string,planet:string,house:string,domain:string,method:string,sign:string,priority:string} $parsed
     * @return array{kind:string,planet:string,house:string,domain:string,method:string,sign:string,priority:string}
     */
    private function localizeSkeletonFields(array $parsed): array
    {
        $parsed['planet'] = $this->planetEs($parsed['planet']);
        $parsed['domain'] = $this->themeLexiconEs($parsed['domain']);
        $parsed['method'] = $this->themeLexiconEs($parsed['method']);
        $parsed['priority'] = $this->themeLexiconEs($parsed['priority']);
        $parsed['sign'] = $this->themeLexiconEs($parsed['sign']);

        return $parsed;
    }

    /**
     * @param array{kind:string,planet:string,house:string,domain:string,method:string,sign:string,priority:string} $parsed
     */
    private function renderDailySkeletonVariant(array $parsed, int $variant, string $weekday, int $dayIndex): string
    {
        $planet = $parsed['planet'];
        $house = $parsed['house'];
        $domain = $parsed['domain'];
        $method = $parsed['method'];
        $sign = $parsed['sign'];
        $priority = $parsed['priority'];
        $dayHint = $this->weekdayHintEs($weekday, $dayIndex);

        if ($parsed['kind'] === 'planet_activate') {
            $variants = [
                "{$planet} en tu casa {$house} pone el foco en {$priority}. Hoy, priorizá {$method}.",
                "{$dayHint}el cielo pide {$priority} (casa {$house} / {$planet}). Para {$sign}, sostené con {$method}.",
                "Casa {$house} activa: {$priority}. {$planet} acompaña si avanzás con {$method}.",
                "Para {$sign}, el mensaje es claro — {$priority}. Un paso concreto vía {$method}.",
                "{$priority}: ese es el acento de {$planet} en la casa {$house}. Cerrá el día con {$method}.",
                "Menos teoría, más vínculo: {$planet} (casa {$house}) favorece {$method} frente a {$priority}.",
            ];
            return $this->sentenceCaseEs($variants[$variant % count($variants)]);
        }

        // ruler_support
        $variants = [
            "{$planet} desde la casa {$house} marca hoy el eje de {$domain}. Conviene {$method}.",
            "{$dayHint}el acento está en {$domain}: tu regente {$planet} (casa {$house}) acompaña si avanzás con {$method}.",
            "Casa {$house} en juego — {$planet} sostiene {$domain}. Elegí un gesto concreto vía {$method}.",
            "Para {$sign}, {$domain} responde mejor con {$method}. {$planet} desde la casa {$house} da el empujón.",
            "{$dayHint}ordená {$domain} sin drama. {$planet} en apoyo (casa {$house}) premia {$method}.",
            "Un solo foco: {$domain}. Usá {$method} y dejá que {$planet} desde la casa {$house} haga de sostén.",
        ];
        return $this->sentenceCaseEs($variants[$variant % count($variants)]);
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

    private function weekdayHintEs(string $weekday, int $dayIndex): string
    {
        $key = mb_strtolower(trim($weekday));
        $map = [
            'monday' => 'Lunes: ',
            'lunes' => 'Lunes: ',
            'tuesday' => 'Martes: ',
            'martes' => 'Martes: ',
            'wednesday' => 'Miércoles: ',
            'miércoles' => 'Miércoles: ',
            'thursday' => 'Jueves: ',
            'jueves' => 'Jueves: ',
            'friday' => 'Viernes: ',
            'viernes' => 'Viernes: ',
            'saturday' => 'Sábado: ',
            'sábado' => 'Sábado: ',
            'sunday' => 'Domingo: ',
            'domingo' => 'Domingo: ',
        ];
        if (isset($map[$key])) {
            return $map[$key];
        }
        $fallback = ['Hoy ', 'Esta jornada ', 'En el día ', 'Ahora ', 'Para hoy ', 'En esta fecha ', 'Hoy '];
        return $fallback[$dayIndex % count($fallback)];
    }

    private function insightCoreFingerprint(string $text): string
    {
        $core = trim($text);
        $core = preg_replace(
            '/^(Lunes|Martes|Miércoles|Miercoles|Jueves|Viernes|Sábado|Sabado|Domingo|Hoy|Esta jornada|En el día|Ahora|Para hoy|En esta fecha)\s*[:—\-]\s*/iu',
            '',
            $core
        ) ?? $core;

        return mb_strtolower(trim($core));
    }

    private function diversifyInsightLine(string $text, int $priorCount, string $weekday, int $dayIndex): string
    {
        $core = $this->insightCoreFingerprint($text);
        $variantsByNeedle = [
            'buena ventana para presentar' => [
                'Buena ventana para presentar, proponer o compartir una novedad personal con confianza y calidez.',
                'Si tenés algo para mostrar, este es un buen momento: presentá o compartí con calidez.',
                'Hoy favorece sacar a la luz una novedad personal — con confianza, sin forzar.',
                'Conviene proponer o compartir un avance propio: el tono cálido abre puertas.',
            ],
            'si te sentís reactivo' => [
                'Si te sentís reactivo/a, reducí estímulos: menos conversaciones, tareas más simples y una pausa corta antes de responder.',
                'Bajá la intensidad: menos inputs, tareas más simples y una pausa breve antes de contestar.',
                'Cuando sube la reactividad, simplificá el día y tomá aire antes de responder.',
                'Priorizá calma operativa: menos charlas, menos ruido y un reset corto.',
            ],
            'nutrición, descanso' => [
                'Nutrición, descanso y un poco de juego estabilizan la motivación y bajan el ruido emocional.',
                'Cuerpo primero: comer bien, descansar y sumar un toque de juego para sostener el ánimo.',
                'Hoy el cuidado básico (comida, descanso, ocio liviano) ordena la motivación.',
                'Estabilizá el día con pausas reales: nutrición, descanso y un gesto lúdico.',
            ],
            'elegí una acción' => [
                'Elegí una acción que refleje tus prioridades reales, no la urgencia del momento.',
                'Un solo gesto alineado a lo importante alcanza: dejá lo urgente en segundo plano.',
                'Hoy gana la prioridad consciente: una acción clara vale más que muchas apuradas.',
                'Ordená el día eligiendo qué sí importa — y soltá lo que solo apura.',
            ],
        ];

        foreach ($variantsByNeedle as $needle => $variants) {
            if (str_contains($core, $needle)) {
                return $variants[$priorCount % count($variants)];
            }
        }

        $hint = rtrim($this->weekdayHintEs($weekday, $dayIndex), ': ');
        $altClosings = [
            ' Tomalo con calma.',
            ' Un paso a la vez alcanza.',
            ' Priorizá lo esencial.',
            ' Sin apuro, con foco.',
        ];
        if ($hint !== '' && !str_starts_with(mb_strtolower($text), mb_strtolower($hint))) {
            return $hint . ' — ' . lcfirst($text);
        }

        return rtrim($text, ". \t") . $altClosings[$priorCount % count($altClosings)];
    }

    private function weekdayEs(string $weekday): string
    {
        $map = [
            'monday' => 'Lunes',
            'tuesday' => 'Martes',
            'wednesday' => 'Miércoles',
            'thursday' => 'Jueves',
            'friday' => 'Viernes',
            'saturday' => 'Sábado',
            'sunday' => 'Domingo',
        ];
        $key = strtolower(trim($weekday));

        return $map[$key] ?? $weekday;
    }

    private function toSpanish(string $text): string
    {
        // Prefer deterministic FreeAstroAPI templates first — avoids EN leftovers + "y".
        $polished = $this->phraseBookEs($text);
        if ($this->hasEnglishResidue($polished)) {
            $translated = $this->translator->translate($polished, 'en', 'es');
            if ($translated !== '' && !$this->hasEnglishResidue($translated)) {
                $polished = $translated;
            } elseif ($this->hasEnglishResidue($translated) === false && $translated !== '') {
                $polished = $translated;
            } else {
                // Translator may 429 or echo EN; phrase-book the original again after a short retry.
                usleep(120_000);
                $retry = $this->translator->translate($text, 'en', 'es');
                if ($retry !== '' && !$this->hasEnglishResidue($retry)) {
                    $polished = $this->phraseBookEs($retry);
                } else {
                    $polished = $this->phraseBookEs($polished);
                }
            }
        }

        // Final polish pass for any residual English template pieces.
        $polished = $this->phraseBookEs($polished);

        // Never swap and→y while English content words remain (causes "structure y execution").
        if (!$this->hasEnglishResidue($polished)) {
            $polished = preg_replace('/\band\b/i', 'y', $polished) ?? $polished;
        }

        // Always run the theme lexicon so planet/theme leftovers never survive Spanglish.
        return $this->themeLexiconEs($polished);
    }

    /**
     * Deterministic EN→ES rewrite for FreeAstroAPI daily-sign + weekly/personal boilerplate.
     */
    private function phraseBookEs(string $text): string
    {
        $signs = [
            'aries' => 'Aries', 'taurus' => 'Tauro', 'gemini' => 'Géminis', 'cancer' => 'Cáncer',
            'leo' => 'Leo', 'virgo' => 'Virgo', 'libra' => 'Libra', 'scorpio' => 'Escorpio',
            'sagittarius' => 'Sagitario', 'capricorn' => 'Capricornio', 'aquarius' => 'Acuario',
            'pisces' => 'Piscis',
        ];
        $phases = [
            'New Moon' => 'Luna Nueva',
            'Waxing Crescent' => 'Luna Creciente',
            'First Quarter' => 'Cuarto Creciente',
            'Waxing Gibbous' => 'Gibosa Creciente',
            'Full Moon' => 'Luna Llena',
            'Waning Gibbous' => 'Gibosa Menguante',
            'Last Quarter' => 'Cuarto Menguante',
            'Waning Crescent' => 'Luna Menguante',
        ];
        $elements = [
            'fire lens' => 'lente de fuego',
            'earth lens' => 'lente de tierra',
            'air lens' => 'lente de aire',
            'water lens' => 'lente de agua',
        ];

        $domains = [
            'love' => 'amor',
            'career' => 'carrera',
            'money' => 'dinero',
            'health' => 'salud',
            'work' => 'trabajo',
            'finances' => 'finanzas',
            'relationships' => 'vínculos',
        ];
        $methods = $this->methodPhraseMap();

        // Daily-sign template: "With the Moon in X (Phase), Sign picks up the day's sky through a Y lens."
        $text = preg_replace_callback(
            '/\bWith the Moon in\s+([A-Za-z]+)\s*\(([^)]+)\)\s*,\s*([A-Za-z]+)\s+picks up the day\'?s sky through an?\s+([a-z]+)\s+lens\./i',
            static function (array $m) use ($signs, $phases, $elements): string {
                $moonSign = $signs[strtolower($m[1])] ?? $m[1];
                $phase = $phases[$m[2]] ?? ($phases[ucwords(strtolower($m[2]))] ?? $m[2]);
                $sign = $signs[strtolower($m[3])] ?? $m[3];
                $lensKey = strtolower($m[4]) . ' lens';
                $lens = $elements[$lensKey] ?? ('lente de ' . strtolower($m[4]));
                return 'Con la Luna en ' . $moonSign . ' (' . $phase . '), ' . $sign
                    . ' capta el cielo del día a través de una ' . $lens . '.';
            },
            $text
        ) ?? $text;

        // "Your ruler Venus … shaping today's career direction."
        $text = preg_replace_callback(
            '/\bYour ruler\s+([A-Za-z]+)\s+is in a supportive condition from the\s+(\d+)(?:st|nd|rd|th)\s+house,\s+shaping today\'?s\s+([a-z]+)\s+direction\./i',
            function (array $m) use ($domains): string {
                $domain = $domains[strtolower($m[3])] ?? strtolower($m[3]);
                return 'Tu regente ' . $this->planetEs($m[1]) . ' está en una condición de apoyo desde la casa ' . $m[2]
                    . ', marcando la dirección de ' . $this->themeLexiconEs($domain) . ' de hoy.';
            },
            $text
        ) ?? $text;

        // "For Taurus, this works best through structure and execution."
        $text = preg_replace_callback(
            '/\bFor\s+([A-Za-z]+),\s+this works best through\s+([^.]+)\./i',
            function (array $m) use ($signs, $methods): string {
                $sign = $signs[strtolower($m[1])] ?? $m[1];
                $raw = strtolower(trim($m[2]));
                $method = $methods[$raw] ?? $m[2];
                foreach ($methods as $en => $es) {
                    $method = str_ireplace($en, $es, $method);
                }
                $method = $this->themeLexiconEs($method);
                return 'Para ' . $sign . ', esto funciona mejor a través de ' . $method . '.';
            },
            $text
        ) ?? $text;

        // "Center your decisions on career and use structure and execution to convert momentum into concrete results."
        $text = preg_replace_callback(
            '/\bCenter your decisions on\s+([a-z]+)\s+and use\s+(.+?)\s+to convert momentum into concrete results\./i',
            function (array $m) use ($domains, $methods): string {
                $domain = $domains[strtolower($m[1])] ?? strtolower($m[1]);
                $raw = strtolower(trim($m[2]));
                $method = $methods[$raw] ?? $m[2];
                foreach ($methods as $en => $es) {
                    $method = str_ireplace($en, $es, $method);
                }
                $method = $this->themeLexiconEs($method);
                return 'Centrá tus decisiones en ' . $this->themeLexiconEs($domain) . ' y usá ' . $method
                    . ' para convertir el impulso en resultados concretos.';
            },
            $text
        ) ?? $text;

        $text = preg_replace(
            '/\bJupiter activating your\s+(\d+)(?:st|nd|rd|th)\s+house prioritizes professional direction\./i',
            'Júpiter activando tu casa $1 prioriza la dirección profesional.',
            $text
        ) ?? $text;
        $text = preg_replace(
            '/\bMars activating your\s+(\d+)(?:st|nd|rd|th)\s+house prioritizes routine, rest, and energy regulation\./i',
            'Marte activando tu casa $1 prioriza la rutina, el descanso y la regulación de la energía.',
            $text
        ) ?? $text;

        // "Venus activating your 7th house prioritizes relational openness and emotional timing."
        // Also covers health themes like "routine, rest, and energy regulation".
        $priorityPhrases = $this->priorityPhraseMap();
        $text = preg_replace_callback(
            '/\b([A-Za-z]+)\s+activating your\s+(\d+)(?:st|nd|rd|th)\s+house\s+prioritizes\s+([^.]+)\./i',
            function (array $m) use ($priorityPhrases): string {
                $raw = strtolower(trim($m[3]));
                $priority = $priorityPhrases[$raw] ?? $m[3];
                foreach ($priorityPhrases as $en => $es) {
                    $priority = str_ireplace($en, $es, $priority);
                }
                $priority = $this->themeLexiconEs($priority);
                $priorityTrim = mb_strtolower(trim($priority));
                if (
                    !str_starts_with($priorityTrim, 'la ')
                    && !str_starts_with($priorityTrim, 'el ')
                    && !str_starts_with($priorityTrim, 'las ')
                    && !str_starts_with($priorityTrim, 'los ')
                ) {
                    $priority = 'la ' . ltrim($priority);
                }
                return $this->planetEs($m[1]) . ' activando tu casa ' . $m[2] . ' prioriza ' . $priority . '.';
            },
            $text
        ) ?? $text;

        // Insight boilerplate.
        $text = preg_replace(
            '/\bGood window for presenting, pitching, or sharing a personal update with confidence and warmth\./i',
            'Buena ventana para presentar, proponer o compartir una novedad personal con confianza y calidez.',
            $text
        ) ?? $text;
        $text = preg_replace(
            '/\bNourishment, rest, and a bit of play make motivation steadier and reduce emotional noise\./i',
            'Nutrición, descanso y un poco de juego estabilizan la motivación y bajan el ruido emocional.',
            $text
        ) ?? $text;
        $text = preg_replace(
            '/\bIf you feel reactive, reduce input: fewer conversations, simpler tasks, and a short reset before responding\./i',
            'Si te sentís reactivo/a, reducí estímulos: menos conversaciones, tareas más simples y una pausa corta antes de responder.',
            $text
        ) ?? $text;
        $text = preg_replace(
            '/\bChoose a meaningful action that reflects your priorities;\s*emotional momentum supports follow-through\./i',
            'Elegí una acción significativa que refleje tus prioridades; el impulso emocional respalda el seguimiento.',
            $text
        ) ?? $text;
        $text = preg_replace('/\bElige una acción significativa\b/u', 'Elegí una acción significativa', $text) ?? $text;

        $text = preg_replace(
            '/\bpicks up the day\'?s sky through an?\s+([a-z]+)\s+lens/i',
            'capta el cielo del día a través de una lente de $1',
            $text
        ) ?? $text;
        $text = preg_replace('/\bWith the Moon in\s+/i', 'Con la Luna en ', $text) ?? $text;
        $text = preg_replace('/\bMoon in\s+/i', 'Luna en ', $text) ?? $text;
        $text = preg_replace('/\bthe day\'?s sky\b/i', 'el cielo del día', $text) ?? $text;
        $text = preg_replace('/\btoday\'?s\s+(love|career|money|health)\s+direction\b/i', 'dirección de $1 de hoy', $text) ?? $text;
        $text = preg_replace('/\btoday\'?s\b/i', 'de hoy', $text) ?? $text;
        $text = preg_replace('/\bshaping\b/i', 'marcando', $text) ?? $text;
        $text = preg_replace('/\blove direction\b/i', 'dirección del amor', $text) ?? $text;
        $text = preg_replace('/\bcareer direction\b/i', 'dirección de carrera', $text) ?? $text;
        $text = preg_replace('/\bmoney direction\b/i', 'dirección del dinero', $text) ?? $text;
        $text = preg_replace('/\bhealth direction\b/i', 'dirección de la salud', $text) ?? $text;
        $text = preg_replace('/\bprofessional direction\b/i', 'dirección profesional', $text) ?? $text;
        $text = preg_replace('/\bsupportive condition\b/i', 'condición de apoyo', $text) ?? $text;
        $text = preg_replace('/\bprioritizes\b/i', 'prioriza', $text) ?? $text;
        $text = preg_replace('/\bactivating your\b/i', 'activando tu', $text) ?? $text;
        $text = preg_replace('/\bfrom the\s+(\d+)(?:st|nd|rd|th)\s+house\b/i', 'desde la casa $1', $text) ?? $text;
        $text = preg_replace('/\byour\s+(\d+)(?:st|nd|rd|th)\s+house\b/i', 'tu casa $1', $text) ?? $text;
        // Any leftover English ordinal house → "casa N" (never leave "7th house").
        $text = preg_replace('/\b(\d+)(?:st|nd|rd|th)\s+house\b/i', 'casa $1', $text) ?? $text;
        $text = preg_replace('/\bYour ruler\b/i', 'Tu regente', $text) ?? $text;
        $text = preg_replace('/\brelational openness\b/i', 'apertura relacional', $text) ?? $text;
        $text = preg_replace('/\bemotional timing\b/i', 'ritmo emocional', $text) ?? $text;
        $text = preg_replace('/\bemotional honesty\b/i', 'honestidad emocional', $text) ?? $text;
        $text = preg_replace('/\bpicks up\b/i', 'capta', $text) ?? $text;
        $text = preg_replace('/\bthrough a\b/i', 'a través de una', $text) ?? $text;
        $text = preg_replace('/\bthis works best through\b/i', 'esto funciona mejor a través de', $text) ?? $text;
        $text = preg_replace('/\bCenter your decisions on\b/i', 'Centrá tus decisiones en', $text) ?? $text;
        $text = preg_replace('/\bto convert momentum into concrete results\b/i', 'para convertir el impulso en resultados concretos', $text) ?? $text;
        $text = preg_replace('/\bresource stewardship\b/i', 'administración de recursos', $text) ?? $text;
        $text = preg_replace('/\bstructure and execution\b/i', 'estructura y ejecución', $text) ?? $text;
        $text = preg_replace('/\bopenness and emotional honesty\b/i', 'apertura y honestidad emocional', $text) ?? $text;
        $text = preg_replace('/\breliability and follow-through\b/i', 'constancia y seguimiento', $text) ?? $text;

        foreach ($phases as $en => $es) {
            $text = str_ireplace($en, $es, $text);
        }
        foreach ($signs as $en => $es) {
            $text = preg_replace('/\b' . preg_quote($en, '/') . '\b/i', $es, $text) ?? $text;
        }
        foreach ($elements as $en => $es) {
            $text = str_ireplace($en, $es, $text);
        }

        $replacements = [
            'the week centers on' => 'la semana se centra en',
            'with timing led by' => 'con tiempos marcados por',
            'The timeline shows' => 'La línea de tiempo muestra',
            'supportive windows' => 'ventanas de apoyo',
            'pressure windows' => 'ventanas de tensión',
            'so plan around both openings and friction points' => 'así que planificá en torno a aperturas y fricciones',
            'The practical focus is' => 'El foco práctico es',
            'Love is the strongest average score' => 'Amor es el promedio más alto',
            'while Health benefits from extra pacing' => 'mientras Salud pide más ritmo pausado',
            'Dominant topics:' => 'Temas dominantes:',
            'Top exact hits:' => 'Picos exactos:',
            'Focus areas:' => 'Áreas de foco:',
            'Daily Climate' => 'Clima diario',
            'Action & Energy' => 'Acción y energía',
            'Mind & Decisions' => 'Mente y decisiones',
            'Relationships & Bonds' => 'Vínculos y relaciones',
            'Structure & Career' => 'Estructura y carrera',
            'Background Themes' => 'Temas de fondo',
            'Transit Yod' => 'Yod de tránsito',
            'Transit T Square' => 'T-cuadrada de tránsito',
            'daily climate' => 'clima diario',
            'action & energy' => 'acción y energía',
            'mind & decisions' => 'mente y decisiones',
            'relationships & bonds' => 'vínculos y relaciones',
            'structure & career' => 'estructura y carrera',
            'is in a' => 'está en una',
            'water lens' => 'lente de agua',
            'fire lens' => 'lente de fuego',
            'earth lens' => 'lente de tierra',
            'air lens' => 'lente de aire',
            'and use' => 'y usá',
            'concrete results' => 'resultados concretos',
            'emotional noise' => 'ruido emocional',
            'personal update' => 'novedad personal',
            'confidence and warmth' => 'confianza y calidez',
            'simpler tasks' => 'tareas más simples',
            'fewer conversations' => 'menos conversaciones',
            'short reset' => 'pausa corta',
            'before responding' => 'antes de responder',
            'make motivation steadier' => 'estabilizan la motivación',
            'reduce emotional noise' => 'bajan el ruido emocional',
            'If you feel reactive' => 'Si te sentís reactivo/a',
            'reduce input' => 'reducí estímulos',
            'Good window for' => 'Buena ventana para',
            'works best through' => 'funciona mejor a través de',
            'convert momentum' => 'convertir el impulso',
            'relational openness' => 'apertura relacional',
            'emotional timing' => 'ritmo emocional',
            'emotional honesty' => 'honestidad emocional',
        ];

        // Longer keys first.
        uksort($replacements, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($replacements as $en => $es) {
            $text = str_ireplace($en, $es, $text);
        }

        // "From December 7 to December 13" → "Del 7 de diciembre al 13 de diciembre"
        $months = [
            'january' => 'enero', 'february' => 'febrero', 'march' => 'marzo', 'april' => 'abril',
            'may' => 'mayo', 'june' => 'junio', 'july' => 'julio', 'august' => 'agosto',
            'september' => 'septiembre', 'october' => 'octubre', 'november' => 'noviembre', 'december' => 'diciembre',
        ];
        $text = preg_replace_callback(
            '/\bFrom\s+([A-Za-z]+)\s+(\d{1,2})\s+to\s+([A-Za-z]+)\s+(\d{1,2})\b/i',
            static function (array $m) use ($months): string {
                $m1 = $months[strtolower($m[1])] ?? strtolower($m[1]);
                $m2 = $months[strtolower($m[3])] ?? strtolower($m[3]);
                return 'Del ' . $m[2] . ' de ' . $m1 . ' al ' . $m[4] . ' de ' . $m2;
            },
            $text
        ) ?? $text;
        $text = preg_replace_callback(
            '/\b(January|February|March|April|May|June|July|August|September|October|November|December)\b/i',
            static function (array $m) use ($months): string {
                return $months[strtolower($m[1])] ?? $m[1];
            },
            $text
        ) ?? $text;
        $text = preg_replace('/\bDel\s+([A-Za-záéíóú]+)\s+(\d{1,2})\b/iu', 'Del $2 de $1', $text) ?? $text;
        $text = preg_replace('/\bal\s+([A-Za-záéíóú]+)\s+(\d{1,2})\b/iu', 'al $2 de $1', $text) ?? $text;

        // Generic "Planet Aspect Natal Point" leftovers.
        $planets = [
            'sun' => 'Sol', 'moon' => 'Luna', 'mercury' => 'Mercurio', 'venus' => 'Venus',
            'mars' => 'Marte', 'jupiter' => 'Júpiter', 'saturn' => 'Saturno',
            'uranus' => 'Urano', 'neptune' => 'Neptuno', 'pluto' => 'Plutón',
        ];
        $aspects = [
            'conjunction' => 'conjunción', 'square' => 'cuadratura', 'trine' => 'trígono',
            'opposition' => 'oposición', 'sextile' => 'sextil',
        ];
        $points = [
            'true lilith' => 'Lilith verdadera',
            'ascendant' => 'Ascendente',
            'midheaven' => 'Medio Cielo',
            'ic' => 'Fondo del Cielo',
            'descendant' => 'Descendente',
            'north node' => 'Nodo Norte',
            'south node' => 'Nodo Sur',
            'mars' => 'Marte',
            'moon' => 'Luna',
            'sun' => 'Sol',
            'venus' => 'Venus',
            'mercury' => 'Mercurio',
        ];
        $text = preg_replace_callback(
            '/\b(Sun|Moon|Mercury|Venus|Mars|Jupiter|Saturn|Uranus|Neptune|Pluto)\s+(Conjunction|Square|Trine|Opposition|Sextile)\s+Natal\s+([A-Za-z][A-Za-z\s]+)/i',
            static function (array $m) use ($planets, $aspects, $points): string {
                $p = $planets[strtolower($m[1])] ?? $m[1];
                $a = $aspects[strtolower($m[2])] ?? strtolower($m[2]);
                $pointRaw = trim($m[3]);
                $point = $points[strtolower($pointRaw)] ?? $pointRaw;
                return $p . ' en ' . $a . ' a ' . $point . ' natal';
            },
            $text
        ) ?? $text;

        // Final lexicon pass: planets + FreeAstroAPI theme keywords that slip into Spanglish.
        return $this->themeLexiconEs($text);
    }

    /**
     * Deterministic EN→ES for planets and API theme fragments inside mixed copy.
     */
    private function themeLexiconEs(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return $text;
        }

        $phrases = $this->themePhraseMap();
        uksort($phrases, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($phrases as $en => $es) {
            $text = str_ireplace($en, $es, $text);
        }

        foreach ($this->planetNameMap() as $en => $es) {
            $text = preg_replace('/\b' . preg_quote($en, '/') . '\b/iu', $es, $text) ?? $text;
        }

        // Word-level leftovers common in health/career theme lists.
        $words = [
            'routines' => 'rutinas',
            'routine' => 'rutina',
            'rest' => 'descanso',
            'energy' => 'energía',
            'regulation' => 'regulación',
            'stewardship' => 'administración',
            'execution' => 'ejecución',
            'structure' => 'estructura',
            'boundaries' => 'límites',
            'boundary' => 'límite',
            'pacing' => 'ritmo',
            'follow-through' => 'seguimiento',
            'openness' => 'apertura',
            'reliability' => 'constancia',
            'presence' => 'presencia',
            'warmth' => 'calidez',
            'clarity' => 'claridad',
            'discipline' => 'disciplina',
            'planning' => 'planificación',
            'momentum' => 'impulso',
            'nourishment' => 'nutrición',
            'recovery' => 'recuperación',
            'renewal' => 'renovación',
            'movement' => 'movimiento',
            'sleep' => 'sueño',
            'timing' => 'ritmo',
            'direction' => 'dirección',
            'professional' => 'profesional',
            'relational' => 'relacional',
            'emotional' => 'emocional',
            'honesty' => 'honestidad',
            'patience' => 'paciencia',
            'health' => 'salud',
            'career' => 'carrera',
            'money' => 'dinero',
            'love' => 'amor',
            'work' => 'trabajo',
            'finances' => 'finanzas',
            'relationships' => 'vínculos',
        ];
        uksort($words, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($words as $en => $es) {
            $text = preg_replace('/\b' . preg_quote($en, '/') . '\b/iu', $es, $text) ?? $text;
        }

        $text = preg_replace('/\band\b/i', 'y', $text) ?? $text;
        // Cleanup double articles after lexicon swaps.
        $text = preg_replace('/\bla\s+la\b/iu', 'la', $text) ?? $text;
        $text = preg_replace('/\bel\s+el\b/iu', 'el', $text) ?? $text;
        $text = preg_replace('/\by\s+y\b/iu', 'y', $text) ?? $text;

        return $text;
    }

    private function planetEs(string $planet): string
    {
        $key = strtolower(trim($planet));
        $map = $this->planetNameMap();

        return $map[$key] ?? $planet;
    }

    /**
     * @return array<string, string>
     */
    private function planetNameMap(): array
    {
        return [
            'sun' => 'Sol',
            'moon' => 'Luna',
            'mercury' => 'Mercurio',
            'venus' => 'Venus',
            'mars' => 'Marte',
            'jupiter' => 'Júpiter',
            'saturn' => 'Saturno',
            'uranus' => 'Urano',
            'neptune' => 'Neptuno',
            'pluto' => 'Plutón',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function methodPhraseMap(): array
    {
        return [
            'structure and execution' => 'estructura y ejecución',
            'resource stewardship' => 'administración de recursos',
            'openness and emotional honesty' => 'apertura y honestidad emocional',
            'reliability and follow-through' => 'constancia y seguimiento',
            'patience and pacing' => 'paciencia y ritmo',
            'clarity and boundaries' => 'claridad y límites',
            'warmth and presence' => 'calidez y presencia',
            'discipline and planning' => 'disciplina y planificación',
            'active routines' => 'rutinas activas',
            'active routine' => 'rutina activa',
            'healthy routines' => 'rutinas saludables',
            'daily routines' => 'rutinas diarias',
            'self-care routines' => 'rutinas de autocuidado',
            'steady pacing' => 'ritmo constante',
            'mindful pacing' => 'ritmo consciente',
            'patient pacing' => 'ritmo paciente',
            'clear communication' => 'comunicación clara',
            'honest conversation' => 'conversación honesta',
            'collaborative effort' => 'esfuerzo colaborativo',
            'strategic planning' => 'planificación estratégica',
            'focused effort' => 'esfuerzo enfocado',
            'consistent follow-through' => 'seguimiento constante',
            'creative expression' => 'expresión creativa',
            'financial clarity' => 'claridad financiera',
            'relational care' => 'cuidado relacional',
            'practical care' => 'cuidado práctico',
            'boundary setting' => 'establecimiento de límites',
            'soft boundaries' => 'límites suaves',
            'firm boundaries' => 'límites firmes',
            'grounded action' => 'acción con pies en la tierra',
            'body awareness' => 'conciencia corporal',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function priorityPhraseMap(): array
    {
        return [
            'routine, rest, and energy regulation' => 'la rutina, el descanso y la regulación de la energía',
            'routine, rest, y energy regulation' => 'la rutina, el descanso y la regulación de la energía',
            'relational openness and emotional timing' => 'la apertura relacional y el ritmo emocional',
            'professional direction' => 'la dirección profesional',
            'emotional honesty and timing' => 'la honestidad emocional y el ritmo',
            'clarity and boundaries' => 'la claridad y los límites',
            'structure and execution' => 'la estructura y la ejecución',
            'resource stewardship' => 'la administración de recursos',
            'reliability and follow-through' => 'la constancia y el seguimiento',
            'rest and recovery' => 'el descanso y la recuperación',
            'nourishment and rest' => 'la nutrición y el descanso',
            'sleep and rest' => 'el sueño y el descanso',
            'movement and rest' => 'el movimiento y el descanso',
            'rest and renewal' => 'el descanso y la renovación',
            'energy regulation' => 'la regulación de la energía',
            'emotional regulation' => 'la regulación emocional',
            'stress regulation' => 'la regulación del estrés',
            'daily rhythm' => 'el ritmo diario',
            'body care' => 'el cuidado del cuerpo',
            'self care' => 'el autocuidado',
            'self-care' => 'el autocuidado',
        ];
    }

    /**
     * Multi-word FreeAstroAPI theme fragments (longer keys applied first by callers).
     *
     * @return array<string, string>
     */
    private function themePhraseMap(): array
    {
        return array_merge($this->priorityPhraseMap(), $this->methodPhraseMap(), [
            'routine, rest, and energy regulation' => 'rutina, descanso y regulación de la energía',
            'routine, rest, y energy regulation' => 'rutina, descanso y regulación de la energía',
            'energy regulation' => 'regulación de la energía',
            'emotional regulation' => 'regulación emocional',
            'stress regulation' => 'regulación del estrés',
            'active routines' => 'rutinas activas',
            'active routine' => 'rutina activa',
            'healthy routines' => 'rutinas saludables',
            'daily routines' => 'rutinas diarias',
            'self-care routines' => 'rutinas de autocuidado',
            'rest and recovery' => 'descanso y recuperación',
            'nourishment and rest' => 'nutrición y descanso',
            'sleep and rest' => 'sueño y descanso',
            'movement and rest' => 'movimiento y descanso',
            'rest and renewal' => 'descanso y renovación',
            'body awareness' => 'conciencia corporal',
            'steady pacing' => 'ritmo constante',
            'mindful pacing' => 'ritmo consciente',
            'patient pacing' => 'ritmo paciente',
            'practical care' => 'cuidado práctico',
            'relational care' => 'cuidado relacional',
            'clear communication' => 'comunicación clara',
            'honest conversation' => 'conversación honesta',
            'collaborative effort' => 'esfuerzo colaborativo',
            'strategic planning' => 'planificación estratégica',
            'focused effort' => 'esfuerzo enfocado',
            'consistent follow-through' => 'seguimiento constante',
            'creative expression' => 'expresión creativa',
            'financial clarity' => 'claridad financiera',
            'boundary setting' => 'establecimiento de límites',
            'soft boundaries' => 'límites suaves',
            'firm boundaries' => 'límites firmes',
            'grounded action' => 'acción con pies en la tierra',
            'professional direction' => 'dirección profesional',
            'relational openness' => 'apertura relacional',
            'emotional timing' => 'ritmo emocional',
            'emotional honesty' => 'honestidad emocional',
            'resource stewardship' => 'administración de recursos',
            'structure and execution' => 'estructura y ejecución',
            'openness and emotional honesty' => 'apertura y honestidad emocional',
            'reliability and follow-through' => 'constancia y seguimiento',
            'patience and pacing' => 'paciencia y ritmo',
            'clarity and boundaries' => 'claridad y límites',
            'warmth and presence' => 'calidez y presencia',
            'discipline and planning' => 'disciplina y planificación',
        ]);
    }

    private function stillLooksEnglish(string $text): bool
    {
        return $this->hasEnglishResidue($text) && !$this->hasSpanishSignal($text);
    }

    /** True when English content words remain (even inside mixed ES/EN copy). */
    private function hasEnglishResidue(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        return (bool) preg_match(
            '/\b(with the|your ruler|picks up|today\'?s|through a|supportive|shaping|works best|center your|convert momentum|concrete results|resource stewardship|structure and execution|good window|nourishment|if you feel|reduce input|personal update|emotional noise|follow-through|professional direction|week centers|timeline shows|pressure windows|supporting insights|relational openness|emotional timing|energy regulation|active routines|active routine|7th house|\d+(?:st|nd|rd|th)\s+house)\b/i',
            $text
        ) || (bool) preg_match(
            '/\b(the|with|your|today|through|from|this|that|picks|ruler|momentum|house|shaping|prioritizes|activating|supportive|direction|week|centers|timeline|windows|career|money|health|love|structure|execution|stewardship|openness|reliability|presenting|pitching|confidence|warmth|nourishment|reactive|conversations|tasks|responding|relational|timing|routine|routines|rest|regulation|mars|jupiter|saturn|mercury|uranus|neptune|pluto)\b/i',
            $text
        );
    }

    private function hasSpanishSignal(string $text): bool
    {
        return (bool) preg_match(
            '/\b(el|la|los|las|con|para|hoy|tu|del|una|que|por|capta|casa|regente|semana|dirección|impulsó|impulso|resultados)\b/iu',
            $text
        );
    }

    private function themeEs(string $theme): string
    {
        $key = strtolower(trim($theme));
        $map = $this->keywordMap();
        if (isset($map[$key])) {
            return $map[$key];
        }
        return $theme;
    }

    private function keywordEs(string $keyword): string
    {
        $key = strtolower(trim($keyword));
        $map = $this->keywordMap();
        if (isset($map[$key])) {
            return $map[$key];
        }
        return $this->translator->translate($keyword, 'en', 'es');
    }

    /**
     * @return array<string, string>
     */
    private function keywordMap(): array
    {
        return [
            // FreeAstroAPI weekly/daily keyword set (deterministic ES; avoid translator leftovers).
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
            'energy regulation' => 'Regulación de la energía',
            'active routines' => 'Rutinas activas',
            'recovery' => 'Recuperación',
            'renewal' => 'Renovación',
            'movement' => 'Movimiento',
            'sleep' => 'Sueño',
        ];
    }

    private function colorEs(string $color): string
    {
        $parts = preg_split('/\s*,\s*/', $color) ?: [$color];
        $map = [
            'red' => 'rojo',
            'blue' => 'azul',
            'green' => 'verde',
            'yellow' => 'amarillo',
            'orange' => 'naranja',
            'purple' => 'violeta',
            'violet' => 'violeta',
            'pink' => 'rosa',
            'gold' => 'dorado',
            'silver' => 'plateado',
            'white' => 'blanco',
            'black' => 'negro',
            'brown' => 'marrón',
            'beige' => 'beige',
            'turquoise' => 'turquesa',
            'indigo' => 'índigo',
        ];
        $out = [];
        $seen = [];
        foreach ($parts as $part) {
            $raw = trim((string) $part);
            if ($raw === '') {
                continue;
            }
            $key = strtolower($raw);
            $es = $map[$key] ?? $this->translator->translate($raw, 'en', 'es');
            $norm = mb_strtolower($es);
            if (isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $out[] = $es;
        }
        return implode(', ', $out);
    }
}
