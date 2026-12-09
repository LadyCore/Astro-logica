<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PlanetPosition;

/**
 * Bond-voice midpoints for Carta compuesta (ES/EN).
 *
 * FreeAstroAPI has no composite interpretation text endpoint — midpoints are
 * computed locally from two natal payloads — so these blurbs are authored here
 * to describe el vínculo / el lazo / la carta compartida (not “tú”).
 */
final class CompositeMeanings
{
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
                ? 'The shared chart speaks: listen to the climate of the bond.'
                : 'La carta compartida habla: escuchá el clima del vínculo.');
        }
        if ($body->retrograde) {
            $text .= ' ' . ($locale === 'en'
                ? '(Rx: the bond revisits this theme inward.)'
                : '(Rx: el lazo revisita este tema hacia adentro.)');
        }

        return $text;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function interpretations(string $locale = 'es'): array
    {
        return I18n::normalize($locale) === 'en'
            ? self::interpretationsEn()
            : self::interpretationsEs();
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function interpretationsEs(): array
    {
        return [
            'asc' => [
                'aries' => 'El Ascendente del vínculo en Aries entra al mundo con impulso: presencia directa y arranque vital del lazo.',
                'taurus' => 'El Ascendente del vínculo en Tauro se muestra sereno y sensorial: presencia firme, ritmo compartido.',
                'gemini' => 'El Ascendente del vínculo en Géminis dialoga con el entorno: presencia curiosa, mente ágil en pareja.',
                'cancer' => 'El Ascendente del vínculo en Cáncer protege y nutre: presencia sensible, nido emocional del lazo.',
                'leo' => 'El Ascendente del vínculo en Leo irradia: presencia cálida que necesita verse y crear juntos.',
                'virgo' => 'El Ascendente del vínculo en Virgo observa y afina: presencia útil, detalle consciente del equipo.',
                'libra' => 'El Ascendente del vínculo en Libra busca armonía: presencia elegante, puente relacional.',
                'scorpio' => 'El Ascendente del vínculo en Escorpio mira en profundidad: presencia intensa, frontera clara del lazo.',
                'sagittarius' => 'El Ascendente del vínculo en Sagitario abre horizonte: presencia aventurera y filosófica juntos.',
                'capricorn' => 'El Ascendente del vínculo en Capricornio sostiene estructura: presencia madura, autoridad serena del lazo.',
                'aquarius' => 'El Ascendente del vínculo en Acuario aporta distancia lúcida: presencia original, aire colectivo.',
                'pisces' => 'El Ascendente del vínculo en Piscis filtra lo sutil: presencia empática, umbral poético del lazo.',
                'default' => 'El Ascendente del vínculo marca cómo el lazo se muestra al mundo: la puerta visible de la carta compartida.',
            ],
            'sun' => [
                'aries' => 'Vitalidad directa del vínculo: lideran con autenticidad y movimiento compartido.',
                'taurus' => 'Estabilidad fértil del lazo: construyen con paciencia y placer a dos.',
                'gemini' => 'Mente ágil del vínculo: comunican, aprenden y conectan ideas juntos.',
                'cancer' => 'Brillo protector del lazo: el hogar emocional es el sol de la relación.',
                'leo' => 'Presencia magnética del vínculo: invita a crear y a dejarse ver juntos.',
                'virgo' => 'Luz precisa del lazo: el servicio consciente también ilumina la carta compartida.',
                'libra' => 'Elegancia relacional del vínculo: armonizan sin perder el centro del lazo.',
                'scorpio' => 'Fuerza íntima del lazo: transforman juntos lo que ya no late.',
                'sagittarius' => 'Fuego filosófico del vínculo: expanden sentido y horizonte en pareja.',
                'capricorn' => 'Autoridad serena del lazo: el tiempo premia la constancia compartida.',
                'aquarius' => 'Visión futura del vínculo: innovan con conciencia colectiva a dos.',
                'pisces' => 'Inspiración fluida del lazo: sueñan y canalizan lo sutil juntos.',
                'default' => 'El Sol del vínculo ilumina el propósito que late en el centro del lazo.',
            ],
            'moon' => [
                'aries' => 'Emoción inmediata del vínculo: el lazo siente y actúa sin dramatizar.',
                'taurus' => 'Calma sensorial del lazo: se nutren con lo tangible compartido.',
                'gemini' => 'Ánimo conversador del vínculo: nombran juntos lo que sienten.',
                'cancer' => 'Marea afectiva del lazo: cuidan el nido emocional de la relación.',
                'leo' => 'Corazón visible del vínculo: el lazo necesita reconocimiento cálido.',
                'virgo' => 'Cuidado práctico del lazo: ordenan para sentirse a salvo juntos.',
                'libra' => 'Sensibilidad estética del vínculo: buscan belleza en el lazo.',
                'scorpio' => 'Profundidad emocional del lazo: la intensidad también es clima compartido.',
                'sagittarius' => 'Ánimo viajero del vínculo: la fe alivia el pecho de la relación.',
                'capricorn' => 'Contención madura del lazo: límites que abrazan a ambos.',
                'aquarius' => 'Distancia lúcida del vínculo: sienten sin ahogarse en el lazo.',
                'pisces' => 'Empatía oceánica del lazo: filtran para no diluir la carta compartida.',
                'default' => 'La Luna del vínculo marca el clima emocional del lazo día a día.',
            ],
            'mercury' => [
                'default' => 'Mente en movimiento del vínculo: afinan palabras y escucha en el lazo.',
            ],
            'venus' => [
                'default' => 'Afecto y belleza del lazo: eligen juntos lo que eleva la carta compartida.',
            ],
            'mars' => [
                'default' => 'Deseo en acción del vínculo: canalizan el fuego con propósito a dos.',
            ],
            'jupiter' => [
                'default' => 'Expansión guiada del lazo: crecen sin perder el centro del vínculo.',
            ],
            'saturn' => [
                'default' => 'Estructura sabia del vínculo: el límite también protege el lazo.',
            ],
            'uranus' => [
                'default' => 'Chispa liberadora del lazo: permiten lo inesperado en la carta compartida.',
            ],
            'neptune' => [
                'default' => 'Velo poético del vínculo: intuyen y sueñan sin perderse en el lazo.',
            ],
            'pluto' => [
                'default' => 'Poder profundo del lazo: transforman desde la raíz de la carta compartida.',
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function interpretationsEn(): array
    {
        return [
            'asc' => [
                'aries' => 'The bond’s Aries Ascendant meets the world with drive: direct presence and a vital start for the tie.',
                'taurus' => 'The bond’s Taurus Ascendant shows as calm and sensory: steady shared presence, its own pace.',
                'gemini' => 'The bond’s Gemini Ascendant dialogues with the room: curious presence, agile mind as a pair.',
                'cancer' => 'The bond’s Cancer Ascendant protects and nourishes: sensitive presence, emotional nest of the tie.',
                'leo' => 'The bond’s Leo Ascendant radiates: warm presence that needs to be seen and create together.',
                'virgo' => 'The bond’s Virgo Ascendant observes and refines: useful presence, conscious detail of the team.',
                'libra' => 'The bond’s Libra Ascendant seeks harmony: elegant presence, relational bridge.',
                'scorpio' => 'The bond’s Scorpio Ascendant looks deep: intense presence, clear boundary of the tie.',
                'sagittarius' => 'The bond’s Sagittarius Ascendant opens horizon: adventurous, philosophical presence together.',
                'capricorn' => 'The bond’s Capricorn Ascendant holds structure: mature presence, quiet authority of the tie.',
                'aquarius' => 'The bond’s Aquarius Ascendant brings lucid distance: original presence, collective air.',
                'pisces' => 'The bond’s Pisces Ascendant filters the subtle: empathic presence, poetic threshold of the tie.',
                'default' => 'The bond’s Ascendant marks how the tie shows itself: the visible doorway of the shared chart.',
            ],
            'sun' => [
                'aries' => 'Direct vitality of the bond: they lead with authenticity and shared movement.',
                'taurus' => 'Fertile stability of the tie: they build with patience and pleasure as two.',
                'gemini' => 'Agile mind of the bond: they communicate, learn, and connect ideas together.',
                'cancer' => 'Protective radiance of the tie: the emotional home is the sun of the relationship.',
                'leo' => 'Magnetic presence of the bond: it invites creating and being seen together.',
                'virgo' => 'Precise light of the tie: conscious service also shines in the shared chart.',
                'libra' => 'Relational elegance of the bond: they harmonize without losing the center of the tie.',
                'scorpio' => 'Intimate strength of the tie: they transform together what no longer lives.',
                'sagittarius' => 'Philosophical fire of the bond: they expand meaning and horizon as a pair.',
                'capricorn' => 'Quiet authority of the tie: time rewards shared constancy.',
                'aquarius' => 'Future vision of the bond: they innovate with collective awareness as two.',
                'pisces' => 'Fluid inspiration of the tie: they dream and channel the subtle together.',
                'default' => 'The bond’s Sun lights the purpose that beats at the center of the tie.',
            ],
            'moon' => [
                'aries' => 'Immediate emotion of the bond: the tie feels and acts without drama.',
                'taurus' => 'Sensory calm of the tie: they nourish themselves with what is tangible and shared.',
                'gemini' => 'Conversational mood of the bond: they name together what they feel.',
                'cancer' => 'Affective tide of the tie: they tend the emotional nest of the relationship.',
                'leo' => 'Visible heart of the bond: the tie needs warm recognition.',
                'virgo' => 'Practical care of the tie: they order to feel safe together.',
                'libra' => 'Aesthetic sensitivity of the bond: they seek beauty in the tie.',
                'scorpio' => 'Emotional depth of the tie: intensity is also shared climate.',
                'sagittarius' => 'Traveling spirit of the bond: faith eases the chest of the relationship.',
                'capricorn' => 'Mature containment of the tie: boundaries that embrace both.',
                'aquarius' => 'Lucid distance of the bond: they feel without drowning in the tie.',
                'pisces' => 'Oceanic empathy of the tie: they filter so the shared chart does not dissolve.',
                'default' => 'The bond’s Moon marks the day-to-day emotional climate of the tie.',
            ],
            'mercury' => [
                'default' => 'Mind in motion of the bond: they refine words and listening in the tie.',
            ],
            'venus' => [
                'default' => 'Affection and beauty of the tie: they choose together what elevates the shared chart.',
            ],
            'mars' => [
                'default' => 'Desire in action of the bond: they channel the fire with purpose as two.',
            ],
            'jupiter' => [
                'default' => 'Guided expansion of the tie: they grow without losing the center of the bond.',
            ],
            'saturn' => [
                'default' => 'Wise structure of the bond: the boundary also protects the tie.',
            ],
            'uranus' => [
                'default' => 'Liberating spark of the tie: they allow the unexpected in the shared chart.',
            ],
            'neptune' => [
                'default' => 'Poetic veil of the bond: they intuit and dream without getting lost in the tie.',
            ],
            'pluto' => [
                'default' => 'Deep power of the tie: they transform from the root of the shared chart.',
            ],
        ];
    }
}
