<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PlanetPosition;

/**
 * Shared planet-in-sign copy (same voice as Cielo del día), ES/EN.
 */
final class PlanetMeanings
{
    /** @var array<string, string> */
    public const BODY_GLYPH = [
        'asc' => 'Asc',
        'sun' => '☉', 'moon' => '☽', 'mercury' => '☿', 'venus' => '♀', 'mars' => '♂',
        'jupiter' => '♃', 'saturn' => '♄', 'uranus' => '♅', 'neptune' => '♆', 'pluto' => '♇',
    ];

    /** @var array<string, string> */
    public const SIGN_GLYPH = [
        'aries' => '♈', 'taurus' => '♉', 'gemini' => '♊', 'cancer' => '♋',
        'leo' => '♌', 'virgo' => '♍', 'libra' => '♎', 'scorpio' => '♏',
        'sagittarius' => '♐', 'capricorn' => '♑', 'aquarius' => '♒', 'pisces' => '♓',
    ];

    /** @var list<string> */
    public const PRIMARY_IDS = ['asc', 'sun', 'moon', 'mercury', 'venus', 'mars', 'jupiter'];

    /** @var list<string> */
    public const SECONDARY_IDS = ['saturn', 'uranus', 'neptune', 'pluto'];

    /** @var array<string, string> */
    private const SIGN_ABBR = [
        'ari' => 'aries', 'tau' => 'taurus', 'gem' => 'gemini', 'can' => 'cancer',
        'leo' => 'leo', 'vir' => 'virgo', 'lib' => 'libra', 'sco' => 'scorpio',
        'sag' => 'sagittarius', 'cap' => 'capricorn', 'aqu' => 'aquarius', 'pis' => 'pisces',
    ];

    /** @var array<string, true> */
    private const BODY_IDS = [
        'asc' => true,
        'sun' => true, 'moon' => true, 'mercury' => true, 'venus' => true, 'mars' => true,
        'jupiter' => true, 'saturn' => true, 'uranus' => true, 'neptune' => true, 'pluto' => true,
    ];

    /**
     * @return array<string, array<string, string>>
     */
    public static function interpretations(string $locale = 'es'): array
    {
        return I18n::normalize($locale) === 'en'
            ? self::interpretationsEn()
            : self::interpretationsEs();
    }

    public static function forBody(PlanetPosition $body, string $locale = 'es'): string
    {
        $locale = I18n::normalize($locale);
        $id = strtolower($body->id);
        $sid = strtolower($body->signId);
        $map = self::interpretations($locale);
        if (isset($map[$id][$sid])) {
            $text = $map[$id][$sid];
        } else {
            $text = $map[$id]['default'] ?? ($locale === 'en'
                ? 'The sky speaks: listen to its nuance.'
                : 'El cielo habla: escuchá su matiz.');
        }
        if ($body->retrograde) {
            $text .= ' ' . ($locale === 'en' ? '(Rx: look inward.)' : '(Rx: revisá hacia adentro.)');
        }
        return $text;
    }

    public static function bodyName(string $id, string $locale = 'es'): string
    {
        $id = strtolower($id);
        if ($id === 'ascendant' || $id === 'ascendente') {
            $id = 'asc';
        }
        $names = I18n::normalize($locale) === 'en'
            ? [
                'asc' => 'Ascendant',
                'sun' => 'Sun', 'moon' => 'Moon', 'mercury' => 'Mercury', 'venus' => 'Venus', 'mars' => 'Mars',
                'jupiter' => 'Jupiter', 'saturn' => 'Saturn', 'uranus' => 'Uranus', 'neptune' => 'Neptune', 'pluto' => 'Pluto',
            ]
            : [
                'asc' => 'Ascendente',
                'sun' => 'Sol', 'moon' => 'Luna', 'mercury' => 'Mercurio', 'venus' => 'Venus', 'mars' => 'Marte',
                'jupiter' => 'Júpiter', 'saturn' => 'Saturno', 'uranus' => 'Urano', 'neptune' => 'Neptuno', 'pluto' => 'Plutón',
            ];
        return $names[$id] ?? $id;
    }

    public static function signName(string $signId, string $locale = 'es'): string
    {
        $signId = self::normalizeSignId($signId);
        $names = I18n::normalize($locale) === 'en'
            ? [
                'aries' => 'Aries', 'taurus' => 'Taurus', 'gemini' => 'Gemini', 'cancer' => 'Cancer',
                'leo' => 'Leo', 'virgo' => 'Virgo', 'libra' => 'Libra', 'scorpio' => 'Scorpio',
                'sagittarius' => 'Sagittarius', 'capricorn' => 'Capricorn', 'aquarius' => 'Aquarius', 'pisces' => 'Pisces',
            ]
            : [
                'aries' => 'Aries', 'taurus' => 'Tauro', 'gemini' => 'Géminis', 'cancer' => 'Cáncer',
                'leo' => 'Leo', 'virgo' => 'Virgo', 'libra' => 'Libra', 'scorpio' => 'Escorpio',
                'sagittarius' => 'Sagitario', 'capricorn' => 'Capricornio', 'aquarius' => 'Acuario', 'pisces' => 'Piscis',
            ];
        return $names[$signId] ?? $signId;
    }

    public static function normalizeSignId(string $signOrId): string
    {
        $raw = strtolower(trim($signOrId));
        $known = [
            'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo',
            'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces',
        ];
        if (in_array($raw, $known, true)) {
            return $raw;
        }
        $abbr = substr($raw, 0, 3);
        return self::SIGN_ABBR[$abbr] ?? $raw;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<PlanetPosition>
     */
    public static function positionsFromApi(array $rows, string $locale = 'es'): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = strtolower((string) ($row['id'] ?? $row['name'] ?? ''));
            if ($id === 'ascendant' || $id === 'ascendente') {
                $id = 'asc';
            }
            if ($id === '' || !isset(self::BODY_IDS[$id])) {
                continue;
            }
            $signId = self::normalizeSignId((string) ($row['sign_id'] ?? $row['sign'] ?? ''));
            $degree = (float) ($row['degree_in_sign'] ?? $row['pos'] ?? 0);
            $out[] = new PlanetPosition(
                id: $id,
                name: self::bodyName($id, $locale),
                sign: self::signName($signId, $locale),
                signId: $signId,
                degree: $degree,
                retrograde: (bool) ($row['retrograde'] ?? false),
                absPos: isset($row['abs_pos']) ? (float) $row['abs_pos'] : null,
            );
        }
        return $out;
    }

    /**
     * Ascendant from FreeAstroAPI natal/solar payload (angles_details.asc; house 1 cusp fallback).
     *
     * @param array<string, mixed> $payload
     */
    public static function ascendantFromPayload(array $payload, string $locale = 'es'): ?PlanetPosition
    {
        $detail = null;
        $anglesDetails = $payload['angles_details'] ?? null;
        if (is_array($anglesDetails) && is_array($anglesDetails['asc'] ?? null)) {
            $detail = $anglesDetails['asc'];
        }

        if ($detail === null) {
            $houses = $payload['houses'] ?? null;
            if (is_array($houses)) {
                foreach ($houses as $house) {
                    if (!is_array($house)) {
                        continue;
                    }
                    $num = (int) ($house['house'] ?? $house['name'] ?? 0);
                    if ($num === 1) {
                        $detail = $house;
                        break;
                    }
                }
            }
        }

        if ($detail === null) {
            return null;
        }

        $signId = self::normalizeSignId((string) ($detail['sign_id'] ?? $detail['sign'] ?? ''));
        if ($signId === '') {
            return null;
        }

        $degree = (float) ($detail['pos'] ?? $detail['degree_in_sign'] ?? 0);
        $absPos = isset($detail['abs_pos'])
            ? (float) $detail['abs_pos']
            : (isset($payload['angles']['asc']) ? (float) $payload['angles']['asc'] : null);

        return new PlanetPosition(
            id: 'asc',
            name: self::bodyName('asc', $locale),
            sign: self::signName($signId, $locale),
            signId: $signId,
            degree: $degree,
            retrograde: false,
            absPos: $absPos,
        );
    }

    /**
     * @param list<PlanetPosition> $bodies
     * @param PlanetPosition|null $ascendant Prepend when present and not already in $bodies
     * @return array{primary: list<PlanetPosition>, secondary: list<PlanetPosition>}
     */
    public static function splitPrimarySecondary(array $bodies, ?PlanetPosition $ascendant = null): array
    {
        $byId = [];
        foreach ($bodies as $body) {
            $byId[strtolower($body->id)] = $body;
        }
        if ($ascendant !== null) {
            $byId['asc'] = $ascendant;
        }
        $primary = [];
        foreach (self::PRIMARY_IDS as $id) {
            if (isset($byId[$id])) {
                $primary[] = $byId[$id];
            }
        }
        $secondary = [];
        foreach (self::SECONDARY_IDS as $id) {
            if (isset($byId[$id])) {
                $secondary[] = $byId[$id];
            }
        }
        return ['primary' => $primary, 'secondary' => $secondary];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function interpretationsEs(): array
    {
        return [
            'asc' => [
                'aries' => 'Tu Ascendente Aries entra al mundo con impulso: presencia directa y arranque vital.',
                'taurus' => 'Tu Ascendente Tauro se muestra sereno y sensorial: presencia firme, ritmo propio.',
                'gemini' => 'Tu Ascendente Géminis dialoga con el entorno: presencia curiosa, mente ágil.',
                'cancer' => 'Tu Ascendente Cáncer protege y nutre: presencia sensible, nido emocional.',
                'leo' => 'Tu Ascendente Leo irradia: presencia cálida que necesita verse y crear.',
                'virgo' => 'Tu Ascendente Virgo observa y afina: presencia útil, detalle consciente.',
                'libra' => 'Tu Ascendente Libra busca armonía: presencia elegante, puente relacional.',
                'scorpio' => 'Tu Ascendente Escorpio mira en profundidad: presencia intensa, frontera clara.',
                'sagittarius' => 'Tu Ascendente Sagitario abre horizonte: presencia aventurera y filosófica.',
                'capricorn' => 'Tu Ascendente Capricornio sostiene estructura: presencia madura, autoridad serena.',
                'aquarius' => 'Tu Ascendente Acuario aporta distancia lúcida: presencia original, aire colectivo.',
                'pisces' => 'Tu Ascendente Piscis filtra lo sutil: presencia empática, umbral poético.',
                'default' => 'El Ascendente marca cómo entrás al mundo: tu puerta visible al cielo.',
            ],
            'sun' => [
                'aries' => 'Vitalidad directa: liderá con autenticidad y movimiento.',
                'taurus' => 'Estabilidad fértil: construí con paciencia y placer.',
                'gemini' => 'Mente ágil: comunicá, aprendé, conectá ideas.',
                'cancer' => 'Brillo protector: el hogar emocional es tu sol.',
                'leo' => 'Presencia magnética: creá y dejá que te vean.',
                'virgo' => 'Luz precisa: el servicio consciente también ilumina.',
                'libra' => 'Elegancia relacional: armonizá sin perderte.',
                'scorpio' => 'Fuerza íntima: transforma lo que ya no late.',
                'sagittarius' => 'Fuego filosófico: expandí sentido y horizonte.',
                'capricorn' => 'Autoridad serena: el tiempo premia tu constancia.',
                'aquarius' => 'Visión futura: innová con conciencia colectiva.',
                'pisces' => 'Inspiración fluida: soñá y canalizá lo sutil.',
            ],
            'moon' => [
                'aries' => 'Emoción inmediata: sentí y actuá sin dramatizar.',
                'taurus' => 'Calma sensorial: nutrite con lo tangible.',
                'gemini' => 'Ánimo conversador: nombrá lo que sentís.',
                'cancer' => 'Marea afectiva: cuidá tu nido interior.',
                'leo' => 'Corazón visible: necesitás reconocimiento cálido.',
                'virgo' => 'Cuidado práctico: ordená para sentirte a salvo.',
                'libra' => 'Sensibilidad estética: buscá belleza en el vínculo.',
                'scorpio' => 'Profundidad emocional: no temas la intensidad.',
                'sagittarius' => 'Ánimo viajero: la fe alivia el pecho.',
                'capricorn' => 'Contención madura: límites que abrazan.',
                'aquarius' => 'Distancia lúcida: sentí sin ahogarte.',
                'pisces' => 'Empatía oceánica: filtrá para no diluirte.',
            ],
            'mercury' => ['default' => 'Mente en movimiento: afiná palabras y escucha.'],
            'venus' => ['default' => 'Afecto y belleza: elegí lo que te eleva.'],
            'mars' => ['default' => 'Deseo en acción: canalizá el fuego con propósito.'],
            'jupiter' => ['default' => 'Expansión guiada: crecé sin perder el centro.'],
            'saturn' => ['default' => 'Estructura sabia: el límite también protege.'],
            'uranus' => ['default' => 'Chispa liberadora: permití lo inesperado.'],
            'neptune' => ['default' => 'Velo poético: intuí, soñá, no te pierdas.'],
            'pluto' => ['default' => 'Poder profundo: transformá desde la raíz.'],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function interpretationsEn(): array
    {
        return [
            'asc' => [
                'aries' => 'Your Aries Ascendant meets the world with drive: direct presence and vital start.',
                'taurus' => 'Your Taurus Ascendant shows as calm and sensory: steady presence, own pace.',
                'gemini' => 'Your Gemini Ascendant dialogues with the room: curious presence, agile mind.',
                'cancer' => 'Your Cancer Ascendant protects and nourishes: sensitive presence, emotional nest.',
                'leo' => 'Your Leo Ascendant radiates: warm presence that needs to be seen and create.',
                'virgo' => 'Your Virgo Ascendant observes and refines: useful presence, conscious detail.',
                'libra' => 'Your Libra Ascendant seeks harmony: elegant presence, relational bridge.',
                'scorpio' => 'Your Scorpio Ascendant looks deep: intense presence, clear boundary.',
                'sagittarius' => 'Your Sagittarius Ascendant opens horizon: adventurous, philosophical presence.',
                'capricorn' => 'Your Capricorn Ascendant holds structure: mature presence, quiet authority.',
                'aquarius' => 'Your Aquarius Ascendant brings lucid distance: original presence, collective air.',
                'pisces' => 'Your Pisces Ascendant filters the subtle: empathic presence, poetic threshold.',
                'default' => 'The Ascendant marks how you enter the world: your visible doorway to the sky.',
            ],
            'sun' => [
                'aries' => 'Direct vitality: lead with authenticity and movement.',
                'taurus' => 'Fertile stability: build with patience and pleasure.',
                'gemini' => 'Agile mind: communicate, learn, connect ideas.',
                'cancer' => 'Protective radiance: the emotional home is your sun.',
                'leo' => 'Magnetic presence: create and let yourself be seen.',
                'virgo' => 'Precise light: conscious service also shines.',
                'libra' => 'Relational elegance: harmonize without losing yourself.',
                'scorpio' => 'Intimate strength: transform what no longer lives.',
                'sagittarius' => 'Philosophical fire: expand meaning and horizon.',
                'capricorn' => 'Quiet authority: time rewards your constancy.',
                'aquarius' => 'Future vision: innovate with collective awareness.',
                'pisces' => 'Fluid inspiration: dream and channel the subtle.',
            ],
            'moon' => [
                'aries' => 'Immediate emotion: feel and act without drama.',
                'taurus' => 'Sensory calm: nourish yourself with the tangible.',
                'gemini' => 'Conversational mood: name what you feel.',
                'cancer' => 'Affective tide: tend your inner nest.',
                'leo' => 'Visible heart: you need warm recognition.',
                'virgo' => 'Practical care: order to feel safe.',
                'libra' => 'Aesthetic sensitivity: seek beauty in connection.',
                'scorpio' => 'Emotional depth: do not fear intensity.',
                'sagittarius' => 'Traveling spirit: faith eases the chest.',
                'capricorn' => 'Mature containment: boundaries that embrace.',
                'aquarius' => 'Lucid distance: feel without drowning.',
                'pisces' => 'Oceanic empathy: filter so you do not dissolve.',
            ],
            'mercury' => ['default' => 'Mind in motion: refine words and listening.'],
            'venus' => ['default' => 'Affection and beauty: choose what elevates you.'],
            'mars' => ['default' => 'Desire in action: channel the fire with purpose.'],
            'jupiter' => ['default' => 'Guided expansion: grow without losing center.'],
            'saturn' => ['default' => 'Wise structure: the boundary also protects.'],
            'uranus' => ['default' => 'Liberating spark: allow the unexpected.'],
            'neptune' => ['default' => 'Poetic veil: intuit, dream, do not get lost.'],
            'pluto' => ['default' => 'Deep power: transform from the root.'],
        ];
    }
}
