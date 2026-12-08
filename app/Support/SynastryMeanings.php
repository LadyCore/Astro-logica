<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Brief Spanish/English copy for synastry scores, archetypes, and inter-aspects.
 */
final class SynastryMeanings
{
    /** @var array<string, string> */
    private const ASPECT_GLYPH = [
        'conjunction' => '☌',
        'opposition' => '☍',
        'trine' => '△',
        'square' => '□',
        'sextile' => '⚹',
        'quincunx' => '⚻',
    ];

    /**
     * @param array<string, mixed> $data FreeAstroAPI /api/v2/western/synastry response
     * @return array{
     *   scores: array<string, int|float>,
     *   archetype: array{id: string, label: string, one_liner: string}|null,
     *   aspects: list<array{
     *     a_point: string,
     *     b_point: string,
     *     aspect: string,
     *     glyph: string,
     *     orb: string,
     *     strength: float,
     *     polarity: string,
     *     title: string,
     *     note: string
     *   }>
     * }
     */
    public static function summarize(array $data, string $locale = 'es', int $aspectLimit = 9): array
    {
        $locale = I18n::normalize($locale);
        $syn = is_array($data['synastry'] ?? null) ? $data['synastry'] : [];
        $rawScores = is_array($syn['scores'] ?? null) ? $syn['scores'] : [];
        $scores = [];
        foreach (['overall', 'romance', 'communication', 'stability', 'intimacy', 'growth', 'tension'] as $key) {
            if (isset($rawScores[$key]) && is_numeric($rawScores[$key])) {
                $scores[$key] = (float) $rawScores[$key];
            }
        }

        $archetype = null;
        $rawArch = is_array($syn['archetype'] ?? null) ? $syn['archetype'] : null;
        if ($rawArch !== null) {
            $id = (string) ($rawArch['id'] ?? '');
            $label = self::archetypeLabel($id, (string) ($rawArch['label'] ?? ''), $locale);
            $oneLiner = self::archetypeLine($id, (string) ($rawArch['one_liner'] ?? ''), $locale);
            if ($label !== '' || $oneLiner !== '') {
                $archetype = [
                    'id' => $id,
                    'label' => $label,
                    'one_liner' => $oneLiner,
                ];
            }
        }

        $aspects = [];
        $rows = is_array($syn['aspects'] ?? null) ? $syn['aspects'] : [];
        usort($rows, static function ($a, $b): int {
            $sa = is_array($a) ? (float) ($a['strength'] ?? 0) : 0.0;
            $sb = is_array($b) ? (float) ($b['strength'] ?? 0) : 0.0;
            return $sb <=> $sa;
        });

        $priorityBodies = [
            'asc' => true, 'sun' => true, 'moon' => true, 'mercury' => true,
            'venus' => true, 'mars' => true, 'jupiter' => true,
        ];
        $buildCard = static function (array $row) use ($locale): ?array {
            $aPoint = strtolower((string) ($row['a_point'] ?? ''));
            $bPoint = strtolower((string) ($row['b_point'] ?? ''));
            $aspect = strtolower((string) ($row['aspect'] ?? ''));
            if ($aPoint === '' || $bPoint === '' || $aspect === '') {
                return null;
            }
            $orb = (float) ($row['orb_deg'] ?? $row['delta_deg'] ?? 0);
            $polarity = strtolower((string) ($row['polarity'] ?? 'neutral'));
            return [
                'a_point' => $aPoint,
                'b_point' => $bPoint,
                'aspect' => $aspect,
                'glyph' => self::ASPECT_GLYPH[$aspect] ?? '·',
                'orb' => sprintf('%.1f°', abs($orb)),
                'strength' => (float) ($row['strength'] ?? 0),
                'polarity' => $polarity,
                'title' => self::aspectTitle($aPoint, $bPoint, $aspect, $locale),
                'note' => self::aspectNote($aPoint, $bPoint, $aspect, $polarity, $locale),
            ];
        };

        foreach ($rows as $row) {
            if (!is_array($row) || count($aspects) >= $aspectLimit) {
                break;
            }
            $aPoint = strtolower((string) ($row['a_point'] ?? ''));
            $bPoint = strtolower((string) ($row['b_point'] ?? ''));
            if (!isset($priorityBodies[$aPoint]) && !isset($priorityBodies[$bPoint])) {
                continue;
            }
            $card = $buildCard($row);
            if ($card !== null) {
                $aspects[] = $card;
            }
        }

        if (count($aspects) < $aspectLimit) {
            foreach ($rows as $row) {
                if (!is_array($row) || count($aspects) >= $aspectLimit) {
                    break;
                }
                $card = $buildCard($row);
                if ($card === null) {
                    continue;
                }
                $dup = false;
                foreach ($aspects as $existing) {
                    if (
                        $existing['a_point'] === $card['a_point']
                        && $existing['b_point'] === $card['b_point']
                        && $existing['aspect'] === $card['aspect']
                    ) {
                        $dup = true;
                        break;
                    }
                }
                if (!$dup) {
                    $aspects[] = $card;
                }
            }
        }

        return [
            'scores' => $scores,
            'archetype' => $archetype,
            'aspects' => $aspects,
        ];
    }

    private static function aspectTitle(string $a, string $b, string $aspect, string $locale): string
    {
        $aName = PlanetMeanings::bodyName($a, $locale);
        $bName = PlanetMeanings::bodyName($b, $locale);
        $asp = self::aspectName($aspect, $locale);
        return $aName . ' ' . $asp . ' ' . $bName;
    }

    private static function aspectName(string $aspect, string $locale): string
    {
        $map = $locale === 'en'
            ? [
                'conjunction' => 'conjunction',
                'opposition' => 'opposition',
                'trine' => 'trine',
                'square' => 'square',
                'sextile' => 'sextile',
                'quincunx' => 'quincunx',
            ]
            : [
                'conjunction' => 'conjunción',
                'opposition' => 'oposición',
                'trine' => 'trígono',
                'square' => 'cuadratura',
                'sextile' => 'sextil',
                'quincunx' => 'quincuncio',
            ];
        return $map[$aspect] ?? $aspect;
    }

    private static function aspectNote(
        string $a,
        string $b,
        string $aspect,
        string $polarity,
        string $locale,
    ): string {
        $pair = [$a, $b];
        sort($pair);
        $key = $pair[0] . '|' . $pair[1];

        if ($locale === 'en') {
            return self::aspectNoteEn($key, $aspect, $polarity);
        }
        return self::aspectNoteEs($key, $aspect, $polarity);
    }

    private static function aspectNoteEs(string $pairKey, string $aspect, string $polarity): string
    {
        $hard = in_array($aspect, ['square', 'opposition', 'quincunx'], true)
            || $polarity === 'challenging';

        $byPair = [
            'moon|sun' => $hard
                ? 'El brillo de uno y la necesidad emocional del otro se rozan: hay magnetismo y también desajuste de ritmo.'
                : 'El centro vital de uno alimenta el clima emocional del otro: química cotidiana, reconocimiento fácil.',
            'sun|venus' => $hard
                ? 'Atracción real, con fricción sobre gustos, afecto o cómo se muestran el valor mutuo.'
                : 'Afecto y gusto se encienden: hay belleza en cómo se ven y se eligen.',
            'mars|venus' => $hard
                ? 'Deseo intenso que también disputa el territorio: pasión con aristas.'
                : 'Química corporal y de deseo: el vínculo se mueve, se busca, se enciende.',
            'mercury|moon' => $hard
                ? 'Lo que se dice y lo que se siente no siempre coinciden: conviene traducir con cuidado.'
                : 'Palabra y emoción se entienden: conversar alivia y acerca.',
            'asc|sun' => $hard
                ? 'La presencia de uno desafía la identidad del otro: roce de estilos, aprendizaje de frontera.'
                : 'Uno ilumina cómo el otro aparece en el mundo: reconocimiento al primer contacto.',
            'asc|moon' => $hard
                ? 'El cuerpo relacional y la necesidad afectiva piden ajuste: intimidad con tensión de espacio.'
                : 'Habitar juntos se siente natural: el clima emocional encuentra forma.',
            'mars|sun' => $hard
                ? 'Voluntades fuertes: hay impulso compartido y también competencia por el mando.'
                : 'Energía conjunta: motivan, activan y empujan proyectos.',
            'saturn|venus' => $hard
                ? 'El afecto pide tiempo y prueba: compromiso serio, a veces frío al tacto.'
                : 'El cariño se estructura: hay peso, continuidad y promesa de duración.',
            'jupiter|venus' => $hard
                ? 'Generosidad y exceso: el gusto crece, y también la cuenta emocional.'
                : 'Expansión afectiva: el vínculo se siente generoso, luminoso, posible.',
            'pluto|sun' => $hard
                ? 'Poder e intensidad: la relación transforma o tensiona el centro vital.'
                : 'Profundidad catalítica: algo esencial se mueve entre ustedes.',
            'moon|pluto' => $hard
                ? 'Emoción a profundidad extrema: apego, sombra y regeneración del vínculo.'
                : 'Intimidad que toca capas profundas: el lazo no es superficial.',
        ];

        if (isset($byPair[$pairKey])) {
            return $byPair[$pairKey];
        }

        return match ($aspect) {
            'conjunction' => 'Fusión de temas: lo de uno se vuelve campo compartido; conviene nombrar límites con claridad.',
            'trine' => 'Flujo natural entre ambos puntos: la dinámica se entiende casi sin esfuerzo.',
            'sextile' => 'Puerta abierta: hay oportunidad de colaboración si la eligen activar.',
            'square' => 'Fricción creativa: el roce pide conciencia, no huida.',
            'opposition' => 'Espejo polar: se atraen y se completan, a veces desde extremos.',
            'quincunx' => 'Ajuste fino: no encaja solo; pide adaptación y paciencia.',
            default => 'Un hilo vivo entre ambos mapas: mirá cómo se expresa en lo cotidiano.',
        };
    }

    private static function aspectNoteEn(string $pairKey, string $aspect, string $polarity): string
    {
        $hard = in_array($aspect, ['square', 'opposition', 'quincunx'], true)
            || $polarity === 'challenging';

        $byPair = [
            'moon|sun' => $hard
                ? 'Vitality and emotional need brush: magnetism with a tempo mismatch.'
                : 'One’s core feeds the other’s emotional climate: easy recognition day to day.',
            'sun|venus' => $hard
                ? 'Real attraction, with friction over taste, affection, or how value is shown.'
                : 'Affection and delight light up: beauty in how you see and choose each other.',
            'mars|venus' => $hard
                ? 'Intense desire that also contests territory: passion with edges.'
                : 'Body and desire chemistry: the bond moves, seeks, ignites.',
            'mercury|moon' => $hard
                ? 'What is said and what is felt don’t always match: translate carefully.'
                : 'Word and feeling understand each other: conversation soothes and draws close.',
            'asc|sun' => $hard
                ? 'One’s presence challenges the other’s identity: style clash, boundary learning.'
                : 'One illuminates how the other appears in the world: first-contact recognition.',
            'asc|moon' => $hard
                ? 'Relational body and emotional need ask for adjustment: intimacy with space tension.'
                : 'Living together feels natural: emotional climate finds form.',
            'mars|sun' => $hard
                ? 'Strong wills: shared drive and competition for the lead.'
                : 'Joint energy: you motivate, activate, and push projects.',
            'saturn|venus' => $hard
                ? 'Affection asks for time and proof: serious commitment, sometimes cool to the touch.'
                : 'Care takes structure: weight, continuity, and a promise of duration.',
            'jupiter|venus' => $hard
                ? 'Generosity and excess: delight grows, and so can the emotional bill.'
                : 'Affective expansion: the bond feels generous, bright, possible.',
            'pluto|sun' => $hard
                ? 'Power and intensity: the relationship transforms or stresses the vital center.'
                : 'Catalytic depth: something essential moves between you.',
            'moon|pluto' => $hard
                ? 'Emotion at extreme depth: attachment, shadow, and regeneration of the bond.'
                : 'Intimacy that touches deep layers: the tie is not superficial.',
        ];

        if (isset($byPair[$pairKey])) {
            return $byPair[$pairKey];
        }

        return match ($aspect) {
            'conjunction' => 'Themes fuse: one person’s material becomes shared field; name boundaries clearly.',
            'trine' => 'Natural flow between both points: the dynamic is almost effortless.',
            'sextile' => 'Open door: collaboration is available if you choose to activate it.',
            'square' => 'Creative friction: the rub asks for awareness, not escape.',
            'opposition' => 'Polar mirror: you attract and complete each other, sometimes from extremes.',
            'quincunx' => 'Fine tuning: it doesn’t fit alone; it asks adaptation and patience.',
            default => 'A living thread between both maps: watch how it shows up day to day.',
        };
    }

    private static function archetypeLabel(string $id, string $fallback, string $locale): string
    {
        $map = $locale === 'en'
            ? [
                'soulmates' => 'Soulmates',
                'kindred_spirits' => 'Kindred Spirits',
                'opposites_attract' => 'Opposites Attract',
                'karmic_lesson' => 'Karmic Lesson',
                'steady_rock' => 'Steady Rock',
                'intellectual_powerhouse' => 'Intellectual Powerhouse',
                'magnetic_attraction' => 'Magnetic Attraction',
                'long_term_anchor' => 'Long-Term Anchor',
                'mental_synergy' => 'Mental Synergy',
                'volatile_spark' => 'Volatile Spark',
                'catalyst_for_change' => 'Catalyst for Change',
                'deep_bond' => 'Deep Bond',
                'balanced_connection' => 'Balanced Connection',
                'discordant_layout' => 'Discordant Layout',
            ]
            : [
                'soulmates' => 'Almas afines',
                'kindred_spirits' => 'Espíritus hermanos',
                'opposites_attract' => 'Los opuestos se atraen',
                'karmic_lesson' => 'Lección kármica',
                'steady_rock' => 'Roca estable',
                'intellectual_powerhouse' => 'Potencia intelectual',
                'magnetic_attraction' => 'Atracción magnética',
                'long_term_anchor' => 'Ancla a largo plazo',
                'mental_synergy' => 'Sinergia mental',
                'volatile_spark' => 'Chispa volátil',
                'catalyst_for_change' => 'Catalizador de cambio',
                'deep_bond' => 'Vínculo profundo',
                'balanced_connection' => 'Conexión equilibrada',
                'discordant_layout' => 'Diseño discordante',
            ];

        if ($id !== '' && isset($map[$id])) {
            return $map[$id];
        }
        return $fallback !== '' ? $fallback : ($map[$id] ?? '');
    }

    private static function archetypeLine(string $id, string $fallback, string $locale): string
    {
        if ($locale === 'en') {
            $map = [
                'soulmates' => 'Passion with durability: the bond wants both heat and staying power.',
                'kindred_spirits' => 'Deep emotional understanding with little unnecessary friction.',
                'opposites_attract' => 'Powerful attraction and strong differences: intensity that can spark passion or tension.',
                'karmic_lesson' => 'A demanding dynamic meant for growth — friction with a curriculum.',
                'steady_rock' => 'An unshakable foundation: reliability is the love language.',
                'intellectual_powerhouse' => 'Exceptional mental rapport: ideas are the meeting place.',
                'magnetic_attraction' => 'Strong romantic and physical pull sets the tone.',
                'long_term_anchor' => 'A solid base for building a shared future.',
                'mental_synergy' => 'Great intellectual chemistry and conversational flow.',
                'volatile_spark' => 'High energy, challenging, and potentially transformative.',
                'catalyst_for_change' => 'You push each other to expand beyond familiar ground.',
                'deep_bond' => 'Profound emotional safety is the signature of this link.',
                'balanced_connection' => 'A stable mix of several relationship energies.',
                'discordant_layout' => 'Notable friction that asks for conscious, patient work.',
            ];
            return $map[$id] ?? ($fallback !== '' ? $fallback : '');
        }

        $map = [
            'soulmates' => 'Pasión con duración: el vínculo quiere calor y permanencia a la vez.',
            'kindred_spirits' => 'Comprensión emocional profunda, con poca fricción innecesaria.',
            'opposites_attract' => 'Atracción poderosa y diferencias marcadas: intensidad que enciende pasión o tensión.',
            'karmic_lesson' => 'Dinámica exigente hecha para crecer: roce con programa de estudio.',
            'steady_rock' => 'Base firme: la confiabilidad es el idioma del cariño.',
            'intellectual_powerhouse' => 'Rapport mental excepcional: las ideas son el punto de encuentro.',
            'magnetic_attraction' => 'Tirón romántico y físico fuerte marca el tono.',
            'long_term_anchor' => 'Base sólida para construir un futuro compartido.',
            'mental_synergy' => 'Gran química intelectual y fluidez conversacional.',
            'volatile_spark' => 'Alta energía, desafiante y potencialmente transformadora.',
            'catalyst_for_change' => 'Se empujan a expandirse más allá de lo conocido.',
            'deep_bond' => 'Seguridad emocional profunda es la firma de este lazo.',
            'balanced_connection' => 'Una mezcla estable de varias energías relacionales.',
            'discordant_layout' => 'Fricción notable que pide trabajo consciente y paciente.',
        ];
        return $map[$id] ?? ($fallback !== '' ? $fallback : '');
    }
}
