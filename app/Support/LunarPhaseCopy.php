<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Shared cielo del día / hoy lunar phase blurbs (Rioplatense ES).
 *
 * Composes conjunctions via SpanishConjunction so y→e / o→u stay correct.
 */
final class LunarPhaseCopy
{
    public static function phaseBlurb(string $slug): string
    {
        return match ($slug) {
            'new-moon' => 'Un cielo de comienzos. La Luna invita a plantar intenciones con calma y honestidad.',
            'waxing-crescent' => SpanishConjunction::joinY(
                'La Luna crece',
                'invita a nutrir lo sensible: emociones, hogar y vínculos que sostienen.'
            ),
            'first-quarter' => 'Tensión creativa: decide, ajusta el rumbo y da el siguiente paso con coraje sereno.',
            'waxing-gibbous' => 'Afiná detalles. El cielo favorece la paciencia y el pulido de lo que ya está en marcha.',
            'full-moon' => 'Culminación y revelación. Lo oculto se hace visible; celebra y suelta con lucidez.',
            'waning-gibbous' => 'Tiempo de integrar aprendizajes y ofrecer lo aprendido con generosidad.',
            'last-quarter' => 'Revisión y cierre. Distingue qué conservar y qué dejar atrás.',
            'waning-crescent' => 'Recogimiento sagrado. Descansa, sueña y prepara el próximo ciclo.',
            default => 'La Luna marca el pulso emocional del día.',
        };
    }

    public static function moonSignGloss(string $signId): string
    {
        return match (strtolower($signId)) {
            'aries' => 'impulso vital y coraje limpio.',
            'taurus' => 'placeres simples y constancia sensual.',
            'gemini' => 'curiosidad, palabras y conexiones ágiles.',
            'cancer' => 'cuidado, memoria afectiva y nido interior.',
            'leo' => 'brillo creativo y generosidad del corazón.',
            'virgo' => 'orden amoroso y atención a lo pequeño.',
            'libra' => 'belleza, diálogo y equilibrios delicados.',
            'scorpio' => 'intensidad, verdad profunda y transformación.',
            'sagittarius' => 'fe expansiva y sed de horizonte.',
            'capricorn' => 'estructura, ambición serena y madurez.',
            'aquarius' => SpanishConjunction::joinY('visión colectiva', 'independencia lúcida') . '.',
            'pisces' => 'sueño, empatía y disolución creativa.',
            default => 'escuchá el matiz del signo.',
        };
    }

    public static function fullBlurb(string $phaseSlug, string $moonSignId, string $moonSignName): string
    {
        return self::phaseBlurb($phaseSlug)
            . ' Luna en ' . $moonSignName . ': '
            . self::moonSignGloss($moonSignId);
    }
}
