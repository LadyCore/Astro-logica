<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PlanetPosition;
use App\Support\PlanetMeanings;
use RuntimeException;
use TCPDF;

/**
 * Interim interpretation PDF for Sinastría / Carta compuesta.
 *
 * Canva templates will arrive later from Euge. Until then this ships a working
 * download of the on-screen interpretation content (not a broken button).
 * Dark navy + gold styling matches the product UI.
 */
final class RelationshipReportPdfService
{
    private const NAVY = [8, 12, 28];
    private const GOLD = [212, 175, 95];
    private const CREAM = [236, 228, 210];
    private const MUTED = [168, 176, 198];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
    }

    /**
     * Always ready — no Canva template required for this interim report.
     */
    public function isReady(): bool
    {
        return class_exists(TCPDF::class);
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     * @param array{
     *   scores: array<string, int|float>,
     *   archetype: array{id: string, label: string, one_liner: string}|null,
     *   aspects: list<array<string, mixed>>
     * } $summary
     */
    public function downloadSynastry(array $couple, array $summary, string $locale = 'es'): void
    {
        $locale = $locale === 'en' ? 'en' : 'es';
        $binary = $this->generateSynastry($couple, $summary, $locale);
        $this->emit($binary, $this->filename('sinastria', $couple));
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     * @param list<PlanetPosition> $bodies
     */
    public function downloadComposite(array $couple, array $bodies, string $locale = 'es'): void
    {
        $locale = $locale === 'en' ? 'en' : 'es';
        $binary = $this->generateComposite($couple, $bodies, $locale);
        $this->emit($binary, $this->filename('carta-compuesta', $couple));
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     * @param array{
     *   scores: array<string, int|float>,
     *   archetype: array{id: string, label: string, one_liner: string}|null,
     *   aspects: list<array<string, mixed>>
     * } $summary
     */
    public function generateSynastry(array $couple, array $summary, string $locale = 'es'): string
    {
        if (!$this->isReady()) {
            throw new RuntimeException('TCPDF no está disponible para generar el PDF.');
        }

        $locale = $locale === 'en' ? 'en' : 'es';
        $pdf = $this->newPdf();
        $names = $this->coupleLabel($couple);
        $pdf->SetTitle(($locale === 'en' ? 'Synastry — ' : 'Sinastría — ') . $names);
        $pdf->SetCreator('Astro-lógica');
        $pdf->SetAuthor('Astro-lógica');

        $this->addCoverPage(
            $pdf,
            $locale === 'en' ? 'Synastry' : 'Sinastría',
            $locale === 'en' ? 'Relationship dialogue' : 'Diálogo del vínculo',
            $names,
            $locale === 'en'
                ? 'Interpretation report (design template coming soon)'
                : 'Reporte de interpretación (plantilla de diseño próximamente)',
            $couple,
            $locale,
        );

        $this->addSynastryContent($pdf, $summary, $locale);
        $this->addFooterContact($pdf);

        return $pdf->Output('', 'S');
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     * @param list<PlanetPosition> $bodies
     */
    public function generateComposite(array $couple, array $bodies, string $locale = 'es'): string
    {
        if (!$this->isReady()) {
            throw new RuntimeException('TCPDF no está disponible para generar el PDF.');
        }

        $locale = $locale === 'en' ? 'en' : 'es';
        $pdf = $this->newPdf();
        $names = $this->coupleLabel($couple);
        $pdf->SetTitle(($locale === 'en' ? 'Composite chart — ' : 'Carta compuesta — ') . $names);
        $pdf->SetCreator('Astro-lógica');
        $pdf->SetAuthor('Astro-lógica');

        $this->addCoverPage(
            $pdf,
            $locale === 'en' ? 'Composite chart' : 'Carta compuesta',
            $locale === 'en' ? 'DNA of the bond' : 'ADN del vínculo',
            $names,
            $locale === 'en'
                ? 'Midpoint interpretation report (design template coming soon)'
                : 'Reporte de interpretación de puntos medios (plantilla de diseño próximamente)',
            $couple,
            $locale,
        );

        $this->addCompositeContent($pdf, $bodies, $locale);
        $this->addFooterContact($pdf);

        return $pdf->Output('', 'S');
    }

    private function newPdf(): TCPDF
    {
        $pdf = new class ('P', 'mm', 'A4', true, 'UTF-8', false) extends TCPDF {
            public function Header(): void
            {
            }

            public function Footer(): void
            {
            }
        };
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetMargins(16, 18, 16);
        $pdf->SetCreator('Astro-lógica');

        return $pdf;
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     */
    private function addCoverPage(
        TCPDF $pdf,
        string $title,
        string $eyebrow,
        string $names,
        string $badge,
        array $couple,
        string $locale,
    ): void {
        $pdf->AddPage();
        $pdf->SetFillColor(...self::NAVY);
        $pdf->Rect(0, 0, 210, 297, 'F');

        $pdf->SetTextColor(...self::GOLD);
        $pdf->SetFont('dejavusans', '', 11);
        $pdf->SetXY(16, 28);
        $pdf->Cell(178, 8, 'Astro-lógica', 0, 1, 'C');

        $pdf->SetFont('dejavusans', '', 10);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(178, 6, $eyebrow, 0, 1, 'C');

        $pdf->Ln(8);
        $pdf->SetTextColor(...self::CREAM);
        $pdf->SetFont('dejavusans', 'B', 28);
        $pdf->MultiCell(178, 12, $title, 0, 'C', false, 1);

        $pdf->Ln(4);
        $pdf->SetFont('dejavusans', '', 14);
        $pdf->SetTextColor(...self::GOLD);
        $pdf->MultiCell(178, 8, $names, 0, 'C', false, 1);

        $pdf->Ln(6);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->MultiCell(178, 5, $badge, 0, 'C', false, 1);

        $pdf->Ln(10);
        $pdf->SetDrawColor(...self::GOLD);
        $pdf->Line(60, $pdf->GetY(), 150, $pdf->GetY());
        $pdf->Ln(10);

        $pdf->SetFont('dejavusans', '', 10);
        $pdf->SetTextColor(...self::CREAM);
        $this->writePersonBlock($pdf, $couple['a'], $locale === 'en' ? 'Person A' : 'Persona A', $locale);
        $pdf->Ln(4);
        $this->writePersonBlock($pdf, $couple['b'], $locale === 'en' ? 'Person B' : 'Persona B', $locale);

        $pdf->SetY(268);
        $pdf->SetFont('dejavusans', 'I', 9);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->MultiCell(
            178,
            5,
            $locale === 'en'
                ? 'With feet on the ground and the heart in the stars'
                : 'Con los Pies en la Tierra y el Corazón en las Estrellas',
            0,
            'C',
            false,
            1
        );
    }

    /**
     * @param array<string, mixed> $person
     */
    private function writePersonBlock(TCPDF $pdf, array $person, string $label, string $locale): void
    {
        $name = trim((string) ($person['name'] ?? '')) ?: $label;
        $date = sprintf(
            '%02d/%02d/%04d',
            (int) ($person['day'] ?? 1),
            (int) ($person['month'] ?? 1),
            (int) ($person['year'] ?? 2000),
        );
        $timeKnown = !empty($person['time_known']);
        $time = $timeKnown
            ? sprintf('%02d:%02d', (int) ($person['hour'] ?? 12), (int) ($person['minute'] ?? 0))
            : ($locale === 'en' ? 'unknown' : 'desconocida');
        $city = trim((string) ($person['city'] ?? ''));

        $pdf->SetTextColor(...self::GOLD);
        $pdf->SetFont('dejavusans', 'B', 11);
        $pdf->Cell(178, 6, $name, 0, 1, 'L');
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('dejavusans', '', 9);
        $line = $locale === 'en'
            ? sprintf('Born %s · time %s%s', $date, $time, $city !== '' ? ' · ' . $city : '')
            : sprintf('Nac. %s · hora %s%s', $date, $time, $city !== '' ? ' · ' . $city : '');
        $pdf->MultiCell(178, 5, $line, 0, 'L', false, 1);
    }

    /**
     * @param array{
     *   scores: array<string, int|float>,
     *   archetype: array{id: string, label: string, one_liner: string}|null,
     *   aspects: list<array<string, mixed>>
     * } $summary
     */
    private function addSynastryContent(TCPDF $pdf, array $summary, string $locale): void
    {
        $pdf->AddPage();
        $pdf->SetFillColor(...self::NAVY);
        $pdf->Rect(0, 0, 210, 297, 'F');

        $pdf->SetTextColor(...self::GOLD);
        $pdf->SetFont('dejavusans', 'B', 16);
        $pdf->Cell(
            178,
            8,
            $locale === 'en' ? 'Reading the dynamic' : 'Lectura de la dinámica',
            0,
            1,
            'L'
        );
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->MultiCell(
            178,
            5,
            $locale === 'en'
                ? 'Not generic compatibility: the concrete dialogue between two maps.'
                : 'No es compatibilidad genérica: es el diálogo concreto entre dos mapas.',
            0,
            'L',
            false,
            1
        );
        $pdf->Ln(4);

        $archetype = is_array($summary['archetype'] ?? null) ? $summary['archetype'] : null;
        if ($archetype !== null) {
            $pdf->SetTextColor(...self::GOLD);
            $pdf->SetFont('dejavusans', 'B', 11);
            $pdf->Cell(
                178,
                6,
                $locale === 'en' ? 'Bond archetype' : 'Arquetipo del vínculo',
                0,
                1,
                'L'
            );
            $pdf->SetTextColor(...self::CREAM);
            $pdf->SetFont('dejavusans', 'B', 13);
            $pdf->MultiCell(178, 6, (string) ($archetype['label'] ?? ''), 0, 'L', false, 1);
            $pdf->SetFont('dejavusans', '', 10);
            $pdf->SetTextColor(...self::MUTED);
            $pdf->MultiCell(178, 5, (string) ($archetype['one_liner'] ?? ''), 0, 'L', false, 1);
            $pdf->Ln(3);
        }

        $scores = is_array($summary['scores'] ?? null) ? $summary['scores'] : [];
        if ($scores !== []) {
            $pdf->SetTextColor(...self::GOLD);
            $pdf->SetFont('dejavusans', 'B', 11);
            $pdf->Cell(
                178,
                6,
                $locale === 'en' ? 'Relationship pulses' : 'Pulsos de la relación',
                0,
                1,
                'L'
            );
            $labels = $locale === 'en'
                ? [
                    'overall' => 'Overall', 'romance' => 'Romance', 'communication' => 'Communication',
                    'stability' => 'Stability', 'intimacy' => 'Intimacy', 'growth' => 'Growth', 'tension' => 'Tension',
                ]
                : [
                    'overall' => 'General', 'romance' => 'Romance', 'communication' => 'Comunicación',
                    'stability' => 'Estabilidad', 'intimacy' => 'Intimidad', 'growth' => 'Crecimiento', 'tension' => 'Tensión',
                ];
            $pdf->SetFont('dejavusans', '', 10);
            foreach (['overall', 'romance', 'communication', 'stability', 'intimacy', 'growth', 'tension'] as $key) {
                if (!isset($scores[$key])) {
                    continue;
                }
                $value = (int) round((float) $scores[$key]);
                $pdf->SetTextColor(...self::CREAM);
                $pdf->Cell(70, 6, (string) ($labels[$key] ?? $key), 0, 0, 'L');
                $pdf->SetTextColor(...self::GOLD);
                $pdf->Cell(30, 6, (string) $value, 0, 1, 'R');
            }
            $pdf->Ln(4);
        }

        $aspects = is_array($summary['aspects'] ?? null) ? $summary['aspects'] : [];
        if ($aspects !== []) {
            $pdf->SetTextColor(...self::GOLD);
            $pdf->SetFont('dejavusans', 'B', 11);
            $pdf->Cell(
                178,
                6,
                $locale === 'en' ? 'Key aspects between you' : 'Aspectos clave entre ustedes',
                0,
                1,
                'L'
            );
            $pdf->Ln(1);

            foreach ($aspects as $aspect) {
                if (!is_array($aspect)) {
                    continue;
                }
                if ($pdf->GetY() > 260) {
                    $pdf->AddPage();
                    $pdf->SetFillColor(...self::NAVY);
                    $pdf->Rect(0, 0, 210, 297, 'F');
                }
                $glyph = (string) ($aspect['glyph'] ?? '·');
                $title = (string) ($aspect['title'] ?? '');
                $orb = (string) ($aspect['orb'] ?? '');
                $note = (string) ($aspect['note'] ?? '');

                $pdf->SetTextColor(...self::CREAM);
                $pdf->SetFont('dejavusans', 'B', 11);
                $pdf->MultiCell(178, 6, trim($glyph . '  ' . $title), 0, 'L', false, 1);
                if ($orb !== '') {
                    $pdf->SetTextColor(...self::GOLD);
                    $pdf->SetFont('dejavusans', '', 9);
                    $pdf->Cell(
                        178,
                        5,
                        ($locale === 'en' ? 'Orb ' : 'Orbe ') . $orb,
                        0,
                        1,
                        'L'
                    );
                }
                if ($note !== '') {
                    $pdf->SetTextColor(...self::MUTED);
                    $pdf->SetFont('dejavusans', '', 9);
                    $pdf->MultiCell(178, 4.5, $note, 0, 'L', false, 1);
                }
                $pdf->Ln(3);
            }
        }
    }

    /**
     * @param list<PlanetPosition> $bodies
     */
    private function addCompositeContent(TCPDF $pdf, array $bodies, string $locale): void
    {
        $pdf->AddPage();
        $pdf->SetFillColor(...self::NAVY);
        $pdf->Rect(0, 0, 210, 297, 'F');

        $pdf->SetTextColor(...self::GOLD);
        $pdf->SetFont('dejavusans', 'B', 16);
        $pdf->Cell(
            178,
            8,
            $locale === 'en' ? 'Reading the bond' : 'Interpretación del vínculo',
            0,
            1,
            'L'
        );
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->MultiCell(
            178,
            5,
            $locale === 'en'
                ? 'Midpoint reading: the climate of the tie as if it were its own chart.'
                : 'Lectura de los puntos medios: el clima del lazo como si fuera una carta propia.',
            0,
            'L',
            false,
            1
        );
        $pdf->Ln(4);

        foreach ($bodies as $body) {
            if (!($body instanceof PlanetPosition)) {
                continue;
            }
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
                $pdf->SetFillColor(...self::NAVY);
                $pdf->Rect(0, 0, 210, 297, 'F');
            }

            $id = strtolower($body->id);
            $name = PlanetMeanings::bodyName($id, $locale);
            $sign = PlanetMeanings::signName($body->signId, $locale);
            $glyph = PlanetMeanings::BODY_GLYPH[$id] ?? '·';
            $signGlyph = PlanetMeanings::SIGN_GLYPH[strtolower($body->signId)] ?? '';
            $degree = $body->degreeFormatted();
            $rx = $body->retrograde ? ' Rx' : '';
            $note = PlanetMeanings::forBody($body, $locale);

            $pdf->SetTextColor(...self::CREAM);
            $pdf->SetFont('dejavusans', 'B', 11);
            $pdf->Cell(90, 6, sprintf('%s  %s', $glyph, $name), 0, 0, 'L');
            $pdf->SetTextColor(...self::GOLD);
            $pdf->SetFont('dejavusans', '', 10);
            $pdf->Cell(
                88,
                6,
                trim(sprintf('%s %s  %s%s', $signGlyph, $sign, $degree, $rx)),
                0,
                1,
                'R'
            );
            $pdf->SetTextColor(...self::MUTED);
            $pdf->SetFont('dejavusans', '', 9);
            $pdf->MultiCell(178, 4.5, $note, 0, 'L', false, 1);
            $pdf->Ln(3);
        }
    }

    private function addFooterContact(TCPDF $pdf): void
    {
        $email = (string) (($this->config['chat_pack']['contact_email'] ?? null) ?: 'astro.logica.uge@gmail.com');
        $y = max(275.0, (float) $pdf->GetY() + 6);
        if ($y > 285) {
            $pdf->AddPage();
            $pdf->SetFillColor(...self::NAVY);
            $pdf->Rect(0, 0, 210, 297, 'F');
            $y = 275;
        }
        $pdf->SetY($y);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->Cell(178, 5, '@astrologica5  ·  ' . $email, 0, 1, 'C');
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     */
    private function coupleLabel(array $couple): string
    {
        $a = trim((string) ($couple['a']['name'] ?? 'A')) ?: 'A';
        $b = trim((string) ($couple['b']['name'] ?? 'B')) ?: 'B';

        return $a . ' + ' . $b;
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     */
    private function filename(string $kind, array $couple): string
    {
        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $this->coupleLabel($couple)) ?: 'vinculo';

        return strtolower($kind) . '-' . strtolower($slug) . '.pdf';
    }

    private function emit(string $binary, string $filename): void
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $binary;
    }
}
