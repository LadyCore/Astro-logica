<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Local Spanish labels + editorial blurbs for FreeAstroAPI Chinese calendar.
 * API returns EN zodiac / stem_element; we never rely on lang=es (not offered).
 */
final class ChineseZodiac
{
    public const ANIMALS = [
        'rat', 'ox', 'tiger', 'rabbit', 'dragon', 'snake',
        'horse', 'goat', 'monkey', 'rooster', 'dog', 'pig',
    ];

    public const ELEMENTS = ['wood', 'fire', 'earth', 'metal', 'water'];

    /** @var array<string, string> */
    private const ANIMAL_ES = [
        'rat' => 'Rata',
        'ox' => 'Buey',
        'tiger' => 'Tigre',
        'rabbit' => 'Conejo',
        'dragon' => 'Dragón',
        'snake' => 'Serpiente',
        'horse' => 'Caballo',
        'goat' => 'Cabra',
        'monkey' => 'Mono',
        'rooster' => 'Gallo',
        'dog' => 'Perro',
        'pig' => 'Cerdo',
    ];

    /** Canonical slug → public JPEG filename (Euge’s art, ES names). */
    /** @var array<string, string> */
    private const ANIMAL_ART = [
        'rat' => 'rata.jpg',
        'ox' => 'buey.jpg',
        'tiger' => 'tigre.jpg',
        'rabbit' => 'conejo.jpg',
        'dragon' => 'dragon.jpg',
        'snake' => 'serpiente.jpg',
        'horse' => 'caballo.jpg',
        'goat' => 'cabra.jpg',
        'monkey' => 'mono.jpg',
        'rooster' => 'gallo.jpg',
        'dog' => 'perro.jpg',
        'pig' => 'cerdo.jpg',
    ];

    /** @var array<string, string> */
    private const ELEMENT_ES = [
        'wood' => 'Madera',
        'fire' => 'Fuego',
        'earth' => 'Tierra',
        'metal' => 'Metal',
        'water' => 'Agua',
    ];

    /** @var array<string, string> */
    private const ANIMAL_BLURB = [
        'rat' => 'Ingenio ágil y olfato para oportunidades: observás antes de actuar y convertís el detalle en ventaja.',
        'ox' => 'Constancia serena y fuerza paciente: construís con raíces profundas y no abandonás lo esencial.',
        'tiger' => 'Coraje magnético y presencia viva: liderás con instinto y defendés lo que amás sin pedir permiso.',
        'rabbit' => 'Gracia sensible y diplomacia fina: creás armonía, cuidás el vínculo y elegís el momento justo.',
        'dragon' => 'Visión expansiva y carisma natural: inspirás movimientos grandes y elevás el horizonte de quienes te rodean.',
        'snake' => 'Intuición profunda y elegancia estratégica: leés lo oculto y transformás con precisión silenciosa.',
        'horse' => 'Libertad vital y ritmo generoso: avanzás con brío, necesitás horizonte abierto y compartís tu fuego.',
        'goat' => 'Creatividad cálida y empatía artística: nutrís belleza, cuidás el clima emocional y preferís la cooperación.',
        'monkey' => 'Juego inteligente y versatilidad brillante: improvisás con talento, conectás ideas y desarmás lo rígido.',
        'rooster' => 'Claridad puntual y orgullo pulido: ordenás con estilo, hablás con precisión y elevás el estándar.',
        'dog' => 'Lealtad lúcida y corazón protector: sostenés lo justo, cuidás a los tuyos y no traicionás tu brújula.',
        'pig' => 'Generosidad sensata y placer honesto: disfrutás sin culpa, ofrecés abundancia y buscás paz real.',
    ];

    /** @var array<string, string> */
    private const ELEMENT_BLURB = [
        'wood' => 'La Madera aporta crecimiento flexible: expandite con raíces claras.',
        'fire' => 'El Fuego aporta brillo y acción: iluminá sin quemar lo esencial.',
        'earth' => 'La Tierra aporta centro y nutrición: sostené con paciencia fértil.',
        'metal' => 'El Metal aporta corte limpio y valor: refiná con disciplina elegante.',
        'water' => 'El Agua aporta flujo e intuición: adaptate sin perder profundidad.',
    ];

    /** Normalize FreeAstroAPI zodiac string → slug. */
    public static function animalSlug(string $zodiac): string
    {
        $raw = strtolower(trim($zodiac));
        $aliases = [
            'rat' => 'rat', 'rata' => 'rat', 'mouse' => 'rat', '鼠' => 'rat',
            'ox' => 'ox', 'buey' => 'ox', 'buffalo' => 'ox', 'cow' => 'ox', '牛' => 'ox',
            'tiger' => 'tiger', 'tigre' => 'tiger', '虎' => 'tiger',
            'rabbit' => 'rabbit', 'conejo' => 'rabbit', 'hare' => 'rabbit', '兔' => 'rabbit',
            'dragon' => 'dragon', 'dragón' => 'dragon', '龙' => 'dragon', '龍' => 'dragon',
            'snake' => 'snake', 'serpiente' => 'snake', '蛇' => 'snake',
            'horse' => 'horse', 'caballo' => 'horse', '马' => 'horse', '馬' => 'horse',
            'goat' => 'goat', 'sheep' => 'goat', 'ram' => 'goat', 'cabra' => 'goat', '羊' => 'goat',
            'monkey' => 'monkey', 'mono' => 'monkey', '猴' => 'monkey',
            'rooster' => 'rooster', 'chicken' => 'rooster', 'gallo' => 'rooster', '鸡' => 'rooster', '雞' => 'rooster',
            'dog' => 'dog', 'perro' => 'dog', '狗' => 'dog',
            'pig' => 'pig', 'boar' => 'pig', 'cerdo' => 'pig', '猪' => 'pig', '豬' => 'pig',
        ];
        // Strip accents for matching (keeps CJK as-is)
        $folded = self::fold($raw);
        return $aliases[$folded] ?? $aliases[$raw] ?? 'dragon';
    }

    public static function elementSlug(string $element): string
    {
        $raw = strtolower(trim($element));
        $folded = self::fold($raw);
        $aliases = [
            'wood' => 'wood', 'madera' => 'wood',
            'fire' => 'fire', 'fuego' => 'fire',
            'earth' => 'earth', 'tierra' => 'earth',
            'metal' => 'metal',
            'water' => 'water', 'agua' => 'water',
        ];
        return $aliases[$folded] ?? $aliases[$raw] ?? 'earth';
    }

    public static function animalName(string $slug, string $lang = 'es'): string
    {
        $slug = self::animalSlug($slug);
        if ($lang === 'en') {
            return ucfirst($slug === 'ox' ? 'Ox' : $slug);
        }
        return self::ANIMAL_ES[$slug] ?? ucfirst($slug);
    }

    public static function elementName(string $slug, string $lang = 'es'): string
    {
        $slug = self::elementSlug($slug);
        if ($lang === 'en') {
            return ucfirst($slug);
        }
        return self::ELEMENT_ES[$slug] ?? ucfirst($slug);
    }

    public static function animalBlurb(string $slug): string
    {
        return self::ANIMAL_BLURB[self::animalSlug($slug)] ?? '';
    }

    /** Public URL path for the animal JPEG (relative to site root). */
    public static function animalArtUrl(string $slug): string
    {
        $slug = self::animalSlug($slug);
        $file = self::ANIMAL_ART[$slug] ?? self::ANIMAL_ART['dragon'];

        return '/assets/img/chinese-zodiac/' . $file;
    }

    /** Absolute filesystem path for the animal JPEG. */
    public static function animalArtPath(string $slug): string
    {
        $slug = self::animalSlug($slug);
        $file = self::ANIMAL_ART[$slug] ?? self::ANIMAL_ART['dragon'];

        return dirname(__DIR__, 2) . '/public/assets/img/chinese-zodiac/' . $file;
    }

    public static function elementBlurb(string $slug): string
    {
        return self::ELEMENT_BLURB[self::elementSlug($slug)] ?? '';
    }

    /**
     * Build a presentation payload from a calendar API response.
     *
     * @param array<string, mixed> $calendar
     * @return array{
     *   date:string,
     *   animal_slug:string,
     *   animal:string,
     *   animal_zh:string,
     *   element_slug:string,
     *   element:string,
     *   gan_zhi:string,
     *   polarity:string,
     *   blurb:string,
     *   element_blurb:string,
     *   convention:string,
     *   source:string
     * }|null
     */
    public static function fromCalendar(array $calendar, string $lang = 'es'): ?array
    {
        $profiles = is_array($calendar['year_profiles'] ?? null) ? $calendar['year_profiles'] : [];
        $profile = is_array($profiles['lunar_new_year'] ?? null) ? $profiles['lunar_new_year'] : null;
        if ($profile === null) {
            return null;
        }

        $zodiac = (string) ($profile['zodiac'] ?? '');
        $stem = (string) ($profile['stem_element'] ?? '');
        if ($zodiac === '') {
            return null;
        }

        $animalSlug = self::animalSlug($zodiac);
        $elementSlug = self::elementSlug($stem);
        $gregorian = is_array($calendar['gregorian'] ?? null) ? $calendar['gregorian'] : [];
        $date = (string) ($gregorian['date'] ?? ($calendar['date'] ?? ''));

        $polarityRaw = (string) ($profile['stem_polarity'] ?? '');
        $polarity = match (strtolower($polarityRaw)) {
            'yang' => $lang === 'en' ? 'Yang' : 'Yang',
            'yin' => $lang === 'en' ? 'Yin' : 'Yin',
            default => $polarityRaw,
        };

        return [
            'date' => $date,
            'animal_slug' => $animalSlug,
            'animal' => self::animalName($animalSlug, $lang),
            'animal_zh' => (string) ($profile['zodiac_zh'] ?? ''),
            'element_slug' => $elementSlug,
            'element' => self::elementName($elementSlug, $lang),
            'gan_zhi' => (string) ($profile['gan_zhi'] ?? ''),
            'polarity' => $polarity,
            'blurb' => self::animalBlurb($animalSlug),
            'element_blurb' => self::elementBlurb($elementSlug),
            'convention' => 'lunar_new_year',
            'source' => (string) ($calendar['_cache'] ?? 'api'),
        ];
    }

    private static function fold(string $value): string
    {
        $map = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i',
            'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
        ];
        return strtr(strtolower($value), $map);
    }
}
