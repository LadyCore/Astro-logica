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

        return $data;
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
            $lucky['time'] = $this->translator->translate($lucky['time'], 'en', 'es');
        }
        if (isset($lucky['time_window']) && is_array($lucky['time_window'])) {
            $display = (string) ($lucky['time_window']['display'] ?? '');
            if ($display !== '') {
                $lucky['time'] = $this->translator->translate($display, 'en', 'es');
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
        $translated = $this->translator->translate($text, 'en', 'es');
        // MyMemory/GTX sometimes echo English or 429; one paced retry on short failure.
        if ($this->stillLooksEnglish($translated) && $translated === $text) {
            usleep(120_000);
            $retry = $this->translator->translate($text, 'en', 'es');
            if ($retry !== '' && !$this->stillLooksEnglish($retry)) {
                $translated = $retry;
            }
        }
        // Always polish with the FreeAstroAPI phrase book (labels + boilerplate).
        return $this->phraseBookEs($translated);
    }

    /**
     * Deterministic EN→ES rewrite for FreeAstroAPI weekly/personal boilerplate.
     */
    private function phraseBookEs(string $text): string
    {
        $replacements = [
            'From January' => 'Del 1 de enero', // placeholder overwritten by month regex below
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
            'Sun Square Natal Mars' => 'Sol en cuadratura a Marte natal',
            'Mercury Trine Natal Midheaven' => 'Mercurio en trígono al Medio Cielo natal',
            'Sun Conjunction Natal IC' => 'Sol en conjunción al Fondo del Cielo natal',
            'daily climate' => 'clima diario',
            'action & energy' => 'acción y energía',
            'mind & decisions' => 'mente y decisiones',
            'relationships & bonds' => 'vínculos y relaciones',
            'structure & career' => 'estructura y carrera',
        ];
        unset($replacements['From January']);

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
        // Leftover English month names after partial rewrites ("Del December 7 al …").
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

        // Standalone connector only (avoid eating words like "andando").
        $text = preg_replace('/\band\b/i', 'y', $text) ?? $text;

        return $text;
    }

    private function stillLooksEnglish(string $text): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }
        $hasEn = (bool) preg_match('/\b(the|with|your|today|through|from|and|for|this|that|picks|ruler|momentum)\b/i', $text);
        $hasEs = (bool) preg_match('/\b(el|la|los|las|con|para|hoy|tu|del|una|que|por)\b/iu', $text);
        return $hasEn && !$hasEs;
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
            'stability' => 'Estabilidad',
            'intensity' => 'Intensidad',
            'confidence' => 'Confianza',
            'clarity' => 'Claridad',
            'balance' => 'Equilibrio',
            'growth' => 'Crecimiento',
            'focus' => 'Enfoque',
            'creativity' => 'Creatividad',
            'leadership' => 'Liderazgo',
            'sensuality' => 'Sensualidad',
            'practicality' => 'Practicidad',
            'mystery' => 'Misterio',
            'transformation' => 'Transformación',
            'harmony' => 'Armonía',
            'courage' => 'Coraje',
            'patience' => 'Paciencia',
            'intuition' => 'Intuición',
            'ambition' => 'Ambición',
            'healing' => 'Sanación',
            'connection' => 'Conexión',
            'sense' => 'Sentido',
            'meaning' => 'Sentido',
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
