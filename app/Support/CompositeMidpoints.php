<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PlanetPosition;

/**
 * Entry-compatible composite positions: shorter-arc midpoints from two natal payloads.
 * FreeAstroAPI has composite SVG but no public composite JSON calculate endpoint.
 */
final class CompositeMidpoints
{
    /**
     * @param array<string, mixed> $natalA
     * @param array<string, mixed> $natalB
     * @return array{primary: list<PlanetPosition>, secondary: list<PlanetPosition>}
     */
    public static function fromNatalPayloads(array $natalA, array $natalB, string $locale = 'es'): array
    {
        $locale = I18n::normalize($locale);
        $planetsA = PlanetMeanings::positionsFromApi(
            is_array($natalA['planets'] ?? null) ? $natalA['planets'] : [],
            $locale
        );
        $planetsB = PlanetMeanings::positionsFromApi(
            is_array($natalB['planets'] ?? null) ? $natalB['planets'] : [],
            $locale
        );

        $byA = self::indexById($planetsA);
        $byB = self::indexById($planetsB);
        $bodies = [];

        foreach (array_merge(PlanetMeanings::PRIMARY_IDS, PlanetMeanings::SECONDARY_IDS) as $id) {
            if ($id === 'asc') {
                continue;
            }
            if (!isset($byA[$id], $byB[$id])) {
                continue;
            }
            $mid = self::midpointBody($byA[$id], $byB[$id], $locale);
            if ($mid !== null) {
                $bodies[] = $mid;
            }
        }

        $asc = null;
        $ascA = PlanetMeanings::ascendantFromPayload($natalA, $locale);
        $ascB = PlanetMeanings::ascendantFromPayload($natalB, $locale);
        if ($ascA !== null && $ascB !== null) {
            $asc = self::midpointBody($ascA, $ascB, $locale);
        }

        return PlanetMeanings::splitPrimarySecondary($bodies, $asc);
    }

    /**
     * @param list<PlanetPosition> $bodies
     * @return array<string, PlanetPosition>
     */
    private static function indexById(array $bodies): array
    {
        $out = [];
        foreach ($bodies as $body) {
            $out[strtolower($body->id)] = $body;
        }
        return $out;
    }

    private static function midpointBody(PlanetPosition $a, PlanetPosition $b, string $locale): ?PlanetPosition
    {
        $absA = $a->absPos;
        $absB = $b->absPos;
        if ($absA === null || $absB === null) {
            // Fall back from sign+degree when abs_pos is missing.
            $absA = self::absFromSignDegree($a->signId, $a->degree);
            $absB = self::absFromSignDegree($b->signId, $b->degree);
        }
        if ($absA === null || $absB === null) {
            return null;
        }

        $midAbs = self::shorterArcMidpoint($absA, $absB);
        $signIndex = (int) floor($midAbs / 30.0) % 12;
        $signs = [
            'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo',
            'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces',
        ];
        $signId = $signs[$signIndex];
        $degree = fmod($midAbs, 30.0);
        $id = strtolower($a->id);

        return new PlanetPosition(
            id: $id,
            name: PlanetMeanings::bodyName($id, $locale),
            sign: PlanetMeanings::signName($signId, $locale),
            signId: $signId,
            degree: $degree,
            retrograde: $a->retrograde && $b->retrograde,
            absPos: $midAbs,
        );
    }

    private static function shorterArcMidpoint(float $a, float $b): float
    {
        $a = fmod($a + 360.0, 360.0);
        $b = fmod($b + 360.0, 360.0);
        $diff = fmod(($b - $a + 360.0), 360.0);
        if ($diff > 180.0) {
            $mid = $a - ((360.0 - $diff) / 2.0);
        } else {
            $mid = $a + ($diff / 2.0);
        }
        return fmod($mid + 360.0, 360.0);
    }

    private static function absFromSignDegree(string $signId, float $degree): ?float
    {
        $signs = [
            'aries' => 0, 'taurus' => 1, 'gemini' => 2, 'cancer' => 3,
            'leo' => 4, 'virgo' => 5, 'libra' => 6, 'scorpio' => 7,
            'sagittarius' => 8, 'capricorn' => 9, 'aquarius' => 10, 'pisces' => 11,
        ];
        $sid = PlanetMeanings::normalizeSignId($signId);
        if (!isset($signs[$sid])) {
            return null;
        }
        return $signs[$sid] * 30.0 + $degree;
    }
}
