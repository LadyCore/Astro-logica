<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Tropical zodiac season from real Sun ingress instants.
 *
 * The home block used to pick a sign from a fixed month-day table.
 * A season now starts at the verified ingress datetime and lasts until
 * the next Sun ingress, so the hour matters on the boundary day.
 */
final class SolarSeason
{
    /** @var array<string, array{name:string,glyph:string,blurb:string}> */
    private const SIGNS = [
        'aries' => [
            'name' => 'Aries',
            'glyph' => '♈',
            'blurb' => 'Impulso vital y coraje limpio: empezá con fuego consciente.',
        ],
        'taurus' => [
            'name' => 'Tauro',
            'glyph' => '♉',
            'blurb' => 'Placeres simples y constancia sensual: construí con cuerpo y tierra.',
        ],
        'gemini' => [
            'name' => 'Géminis',
            'glyph' => '♊',
            'blurb' => 'Curiosidad, palabras y conexiones ágiles: aprendé en movimiento.',
        ],
        'cancer' => [
            'name' => 'Cáncer',
            'glyph' => '♋',
            'blurb' => 'Cuidado, memoria afectiva y nido interior: protegé lo que amás.',
        ],
        'leo' => [
            'name' => 'Leo',
            'glyph' => '♌',
            'blurb' => 'Brillo creativo y generosidad del corazón: dejá que te vean.',
        ],
        'virgo' => [
            'name' => 'Virgo',
            'glyph' => '♍',
            'blurb' => 'Orden amoroso y atención a lo pequeño: refiná con cuidado.',
        ],
        'libra' => [
            'name' => 'Libra',
            'glyph' => '♎',
            'blurb' => 'Belleza, diálogo y equilibrios delicados: armonizá sin perderte.',
        ],
        'scorpio' => [
            'name' => 'Escorpio',
            'glyph' => '♏',
            'blurb' => 'Intensidad, verdad profunda y transformación: mirá lo que late debajo.',
        ],
        'sagittarius' => [
            'name' => 'Sagitario',
            'glyph' => '♐',
            'blurb' => 'Fe expansiva y sed de horizonte: crecé con sentido y libertad.',
        ],
        'capricorn' => [
            'name' => 'Capricornio',
            'glyph' => '♑',
            'blurb' => 'Tiempo de estructura y ambición serena: consolidá lo esencial con paciencia y propósito.',
        ],
        'aquarius' => [
            'name' => 'Acuario',
            'glyph' => '♒',
            'blurb' => 'Visión colectiva e independencia lúcida: innová sin perder el corazón.',
        ],
        'pisces' => [
            'name' => 'Piscis',
            'glyph' => '♓',
            'blurb' => 'Sueño, empatía y disolución creativa: escuchá lo sutil antes de actuar.',
        ],
    ];

    private const MONTHS_ES = [
        1 => 'ENERO',
        2 => 'FEBRERO',
        3 => 'MARZO',
        4 => 'ABRIL',
        5 => 'MAYO',
        6 => 'JUNIO',
        7 => 'JULIO',
        8 => 'AGOSTO',
        9 => 'SEPTIEMBRE',
        10 => 'OCTUBRE',
        11 => 'NOVIEMBRE',
        12 => 'DICIEMBRE',
    ];

    /**
     * @param list<array{sign:string,at:string}> $ingresses Chronological Sun ingresses
     * @return array{slug:string,name:string,range:string,blurb:string,glyph:string,starts_at:string,ends_at:?string}
     */
    public static function forMoment(\DateTimeImmutable $moment, array $ingresses, string $timezone): array
    {
        $tz = new \DateTimeZone($timezone);
        $local = $moment->setTimezone($tz);
        $parsed = self::parseIngresses($ingresses, $tz);
        if ($parsed === []) {
            return self::unverifiedSeason();
        }

        $currentIndex = null;
        foreach ($parsed as $i => $row) {
            if ($row['at'] <= $local) {
                $currentIndex = $i;
                continue;
            }
            break;
        }

        $next = $currentIndex !== null ? ($parsed[$currentIndex + 1] ?? null) : null;
        if ($currentIndex === null || $next === null) {
            // Without a verified start and a verified next ingress, do not
            // invent a sign or keep showing the last known season.
            return self::unverifiedSeason();
        }

        $current = $parsed[$currentIndex];
        $meta = self::SIGNS[$current['sign']] ?? self::SIGNS['capricorn'];

        return [
            'slug' => $current['sign'],
            'name' => $meta['name'],
            'range' => self::formatRange($current['at'], $next['at'] ?? null),
            'blurb' => $meta['blurb'],
            'glyph' => $meta['glyph'],
            'starts_at' => $current['at']->format(\DateTimeInterface::ATOM),
            'ends_at' => $next['at']->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param list<array{sign:string,at:string}> $ingresses
     * @return list<array{sign:string,at:\DateTimeImmutable}>
     */
    public static function parseIngresses(array $ingresses, \DateTimeZone $tz): array
    {
        $parsed = [];
        foreach ($ingresses as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sign = strtolower(trim((string) ($row['sign'] ?? '')));
            $atRaw = trim((string) ($row['at'] ?? ''));
            if ($sign === '' || $atRaw === '' || !isset(self::SIGNS[$sign])) {
                continue;
            }
            try {
                $at = (new \DateTimeImmutable($atRaw))->setTimezone($tz);
            } catch (\Exception) {
                continue;
            }
            $parsed[] = ['sign' => $sign, 'at' => $at];
        }

        usort(
            $parsed,
            static fn (array $a, array $b): int => $a['at'] <=> $b['at']
        );

        return $parsed;
    }

    public static function formatRange(\DateTimeImmutable $start, ?\DateTimeImmutable $end): string
    {
        $from = self::formatDay($start);
        if ($end === null) {
            return 'DESDE EL ' . $from;
        }

        return 'DEL ' . $from . ' AL ' . self::formatDay($end);
    }

    private static function formatDay(\DateTimeImmutable $moment): string
    {
        $month = self::MONTHS_ES[(int) $moment->format('n')] ?? $moment->format('m');

        return ((int) $moment->format('j')) . ' DE ' . $month;
    }

    /**
     * @param list<array{sign:string,at:string}> $ingresses
     */
    public static function covers(\DateTimeImmutable $moment, array $ingresses, string $timezone): bool
    {
        $tz = new \DateTimeZone($timezone);
        $local = $moment->setTimezone($tz);
        $parsed = self::parseIngresses($ingresses, $tz);
        $hasStart = false;
        $hasEnd = false;
        foreach ($parsed as $row) {
            if ($row['at'] <= $local) {
                $hasStart = true;
            }
            if ($row['at'] > $local) {
                $hasEnd = true;
                break;
            }
        }

        return $hasStart && $hasEnd;
    }

    /**
     * @return array{slug:string,name:string,range:string,blurb:string,glyph:string,starts_at:string,ends_at:?string}
     */
    private static function unverifiedSeason(): array
    {
        return [
            'slug' => '',
            'name' => 'solar',
            'range' => 'INGRESO NO CONFIRMADO',
            'blurb' => 'Todavía no hay un ingreso solar verificado para este momento.',
            'glyph' => '☉',
            'starts_at' => '',
            'ends_at' => null,
        ];
    }
}
