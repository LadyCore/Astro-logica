<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PlanetPosition;
use App\Support\ChartSvgEmbedder;
use App\Support\CompositeMeanings;
use App\Support\PlanetMeanings;
use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Synastry / Composite PDFs from Euge’s Canva templates (FPDI + TCPDF).
 *
 * HARD RULE: Pages 1–2 are pure Canva imports — no text/image overlays, no slogan footer.
 *
 * Content order:
 *   3. Chart + couple identity + slogan footer
 *   4. Interpretation (aspects/pulses or bond midpoints) + contact + slogan footer
 *
 * Coords: config/synastry_report.php · config/composite_report.php
 */
final class RelationshipReportPdfService
{
    /** @var array<string, mixed> */
    private array $synastryLayout;

    /** @var array<string, mixed> */
    private array $compositeLayout;

    private string $synastryTemplatePath;

    private string $compositeTemplatePath;

    private ChartSvgEmbedder $embedder;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
        $syn = $config['synastry_report'] ?? null;
        if (!is_array($syn)) {
            $file = dirname(__DIR__, 2) . '/config/synastry_report.php';
            $syn = is_readable($file) ? require $file : [];
        }
        $this->synastryLayout = is_array($syn) ? $syn : [];
        $this->synastryTemplatePath = (string) ($this->synastryLayout['template']
            ?? dirname(__DIR__, 2) . '/storage/templates/sinastria.pdf');

        $comp = $config['composite_report'] ?? null;
        if (!is_array($comp)) {
            $file = dirname(__DIR__, 2) . '/config/composite_report.php';
            $comp = is_readable($file) ? require $file : [];
        }
        $this->compositeLayout = is_array($comp) ? $comp : [];
        $this->compositeTemplatePath = (string) ($this->compositeLayout['template']
            ?? dirname(__DIR__, 2) . '/storage/templates/carta-compuesta.pdf');

        $this->embedder = new ChartSvgEmbedder(dirname(__DIR__, 2) . '/storage/cache');
    }

    public function synastryTemplatePath(): string
    {
        return $this->synastryTemplatePath;
    }

    public function compositeTemplatePath(): string
    {
        return $this->compositeTemplatePath;
    }

    public function synastryTemplateExists(): bool
    {
        return is_readable($this->synastryTemplatePath);
    }

    public function compositeTemplateExists(): bool
    {
        return is_readable($this->compositeTemplatePath);
    }

    /** @deprecated Prefer synastryTemplateExists() / compositeTemplateExists(). */
    public function isReady(): bool
    {
        return $this->synastryTemplateExists() || $this->compositeTemplateExists();
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     * @param array{
     *   scores: array<string, int|float>,
     *   archetype: array{id: string, label: string, one_liner: string}|null,
     *   aspects: list<array<string, mixed>>
     * } $summary
     */
    public function downloadSynastry(
        array $couple,
        array $summary,
        string $locale = 'es',
        ?string $chartSvg = null,
    ): void {
        $binary = $this->generateSynastry($couple, $summary, $locale, $chartSvg);
        $this->emit($binary, $this->filename('sinastria', $couple));
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     * @param list<PlanetPosition> $bodies
     */
    public function downloadComposite(
        array $couple,
        array $bodies,
        string $locale = 'es',
        ?string $chartSvg = null,
    ): void {
        $binary = $this->generateComposite($couple, $bodies, $locale, $chartSvg);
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
    public function generateSynastry(
        array $couple,
        array $summary,
        string $locale = 'es',
        ?string $chartSvg = null,
    ): string {
        if (!$this->synastryTemplateExists()) {
            throw new RuntimeException(
                'Falta la plantilla PDF. Subí tu archivo de Canva a: storage/templates/sinastria.pdf'
            );
        }

        $locale = $locale === 'en' ? 'en' : 'es';
        $layout = $this->synastryLayout;
        $pdf = $this->newPdf();
        $names = $this->coupleLabel($couple);
        $pdf->SetTitle(($locale === 'en' ? 'Synastry — ' : 'Sinastría — ') . $names);
        $pdf->SetCreator('Astro-lógica');
        $pdf->SetAuthor('Astro-lógica');
        $pdf->SetMargins(0, 0, 0);

        $pageCount = $pdf->setSourceFile($this->synastryTemplatePath);
        if ($pageCount < 1) {
            throw new RuntimeException('La plantilla PDF de sinastría no tiene páginas legibles.');
        }

        try {
            $this->addTemplatePage($pdf, 1);
            if ($pageCount >= 2) {
                $this->addTemplatePage($pdf, 2);
            }
            $this->stampChartAndCouple($pdf, $layout, $couple, $chartSvg, $locale, $pageCount);
            $this->stampSynastryReading($pdf, $layout, $summary, $locale, $pageCount);

            return $pdf->Output('', 'S');
        } finally {
            $this->embedder->cleanup();
        }
    }

    /**
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     * @param list<PlanetPosition> $bodies
     */
    public function generateComposite(
        array $couple,
        array $bodies,
        string $locale = 'es',
        ?string $chartSvg = null,
    ): string {
        if (!$this->compositeTemplateExists()) {
            throw new RuntimeException(
                'Falta la plantilla PDF. Subí tu archivo de Canva a: storage/templates/carta-compuesta.pdf'
            );
        }

        $locale = $locale === 'en' ? 'en' : 'es';
        $layout = $this->compositeLayout;
        $pdf = $this->newPdf();
        $names = $this->coupleLabel($couple);
        $pdf->SetTitle(($locale === 'en' ? 'Composite chart — ' : 'Carta compuesta — ') . $names);
        $pdf->SetCreator('Astro-lógica');
        $pdf->SetAuthor('Astro-lógica');
        $pdf->SetMargins(0, 0, 0);

        $pageCount = $pdf->setSourceFile($this->compositeTemplatePath);
        if ($pageCount < 1) {
            throw new RuntimeException('La plantilla PDF de carta compuesta no tiene páginas legibles.');
        }

        try {
            $this->addTemplatePage($pdf, 1);
            if ($pageCount >= 2) {
                $this->addTemplatePage($pdf, 2);
            }
            $this->stampChartAndCouple($pdf, $layout, $couple, $chartSvg, $locale, $pageCount);
            $this->stampCompositePlanets($pdf, $layout, $bodies, $locale, $pageCount);

            return $pdf->Output('', 'S');
        } finally {
            $this->embedder->cleanup();
        }
    }

    private function newPdf(): Fpdi
    {
        $pdf = new class ('P', 'mm', 'A4', true, 'UTF-8', false) extends Fpdi {
            public function Header(): void
            {
            }

            public function Footer(): void
            {
            }
        };
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false, 0);

        return $pdf;
    }

    /**
     * @param array<string, mixed> $layout
     * @param array{a: array<string, mixed>, b: array<string, mixed>} $couple
     */
    private function stampChartAndCouple(
        Fpdi $pdf,
        array $layout,
        array $couple,
        ?string $chartSvg,
        string $locale,
        int $templatePages,
    ): void {
        $chartCfg = is_array($layout['chart'] ?? null) ? $layout['chart'] : [];
        $identity = is_array($layout['identity'] ?? null) ? $layout['identity'] : [];
        $frames = $this->contentFrames($layout, $templatePages);
        $this->addTemplatePage($pdf, $frames[0]);

        $x = (float) ($chartCfg['svg_x'] ?? 48);
        $w = (float) ($chartCfg['svg_w'] ?? 190);
        $headings = is_array($chartCfg['heading'] ?? null) ? $chartCfg['heading'] : [];
        $headingText = (string) ($headings[$locale] ?? ($locale === 'en' ? 'Relationship chart' : 'Carta del vínculo'));
        $this->stampSectionHeading(
            $pdf,
            $headingText,
            $x,
            $w,
            (float) ($chartCfg['heading_y'] ?? 22),
            (float) ($chartCfg['heading_size'] ?? 16),
            $this->rgb($chartCfg['heading_color'] ?? [28, 24, 68]),
        );

        $svg = is_string($chartSvg) ? trim($chartSvg) : '';
        $y = (float) ($chartCfg['svg_y'] ?? 36);
        $h = (float) ($chartCfg['svg_h'] ?? 178);
        if (!$this->embedder->stamp($pdf, $svg, $x, $y, $w, $h)) {
            $this->stampChartMissing($pdf, $chartCfg, $locale, $x, $y, $w);
        }

        $this->writeField($pdf, $identity['couple'] ?? [], $this->coupleLabel($couple));
        $this->writeField($pdf, $identity['person_a'] ?? [], $this->personLine($couple['a'], 'A', $locale));
        $this->writeField($pdf, $identity['person_b'] ?? [], $this->personLine($couple['b'], 'B', $locale));

        $cities = array_values(array_filter([
            trim((string) ($couple['a']['city'] ?? '')),
            trim((string) ($couple['b']['city'] ?? '')),
        ], static fn (string $c): bool => $c !== ''));
        if ($cities !== []) {
            $place = $locale === 'en'
                ? 'Places · ' . implode(' · ', $cities)
                : 'Lugares · ' . implode(' · ', $cities);
            $this->writeField($pdf, $identity['place_note'] ?? [], $place);
        }

        $this->stampSloganFooter($pdf, $layout);
    }

    /**
     * @param array<string, mixed> $layout
     * @param array{
     *   scores: array<string, int|float>,
     *   archetype: array{id: string, label: string, one_liner: string}|null,
     *   aspects: list<array<string, mixed>>
     * } $summary
     */
    private function stampSynastryReading(
        Fpdi $pdf,
        array $layout,
        array $summary,
        string $locale,
        int $templatePages,
    ): void {
        $cfg = is_array($layout['reading'] ?? null) ? $layout['reading'] : [];
        $frames = $this->contentFrames($layout, $templatePages);
        $frame = $frames[count($frames) > 1 ? 1 : 0];
        $this->addTemplatePage($pdf, $frame);

        $x = (float) ($cfg['left_x'] ?? 34);
        $w = (float) ($cfg['width'] ?? 218);
        $startY = (float) ($cfg['start_y'] ?? 42);
        $bottomY = (float) ($cfg['bottom_y'] ?? 300);
        $titleSize = (float) ($cfg['title_size'] ?? 10);
        $bodySize = (float) ($cfg['body_size'] ?? 9);
        $noteSize = (float) ($cfg['note_size'] ?? 8.2);
        $titleColor = $this->rgb($cfg['title_color'] ?? [28, 24, 68]);
        $metaColor = $this->rgb($cfg['meta_color'] ?? [130, 72, 48]);
        $noteColor = $this->rgb($cfg['note_color'] ?? [48, 44, 62]);
        $headingColor = $this->rgb($cfg['heading_color'] ?? [28, 24, 68]);
        $headings = is_array($cfg['heading'] ?? null) ? $cfg['heading'] : [];
        $subheadings = is_array($cfg['subheading'] ?? null) ? $cfg['subheading'] : [];

        $this->stampSectionHeading(
            $pdf,
            (string) ($headings[$locale] ?? ($locale === 'en' ? 'Reading the dynamic' : 'Lectura de la dinámica')),
            $x,
            $w,
            (float) ($cfg['heading_y'] ?? 20),
            (float) ($cfg['heading_size'] ?? 15),
            $headingColor,
        );
        $this->stampSectionHeading(
            $pdf,
            (string) ($subheadings[$locale] ?? ($locale === 'en' ? 'Aspects and pulses' : 'Aspectos y pulsos')),
            $x,
            $w,
            (float) ($cfg['subheading_y'] ?? 31),
            (float) ($cfg['subheading_size'] ?? 10.5),
            $metaColor,
        );

        $y = $startY;
        $archetype = is_array($summary['archetype'] ?? null) ? $summary['archetype'] : null;
        if ($archetype !== null) {
            $pdf->SetTextColor(...$titleColor);
            $pdf->SetFont('dejavusans', 'B', $titleSize);
            $pdf->SetXY($x, $y);
            $label = (string) ($archetype['label'] ?? '');
            $pdf->Cell(
                $w,
                4.2,
                ($locale === 'en' ? 'Bond archetype · ' : 'Arquetipo del vínculo · ') . $label,
                0,
                1,
                'L'
            );
            $one = trim((string) ($archetype['one_liner'] ?? ''));
            if ($one !== '') {
                $pdf->SetTextColor(...$noteColor);
                $pdf->SetFont('dejavusans', '', $noteSize);
                $pdf->SetXY($x, $y + 4.6);
                $pdf->MultiCell($w, 3.4, $one, 0, 'L', false, 1);
                $y = (float) $pdf->GetY() + 2.5;
            } else {
                $y += 7.0;
            }
        }

        $scores = is_array($summary['scores'] ?? null) ? $summary['scores'] : [];
        if ($scores !== []) {
            $labels = $locale === 'en'
                ? [
                    'overall' => 'Overall', 'romance' => 'Romance', 'communication' => 'Comm.',
                    'stability' => 'Stability', 'intimacy' => 'Intimacy', 'growth' => 'Growth', 'tension' => 'Tension',
                ]
                : [
                    'overall' => 'General', 'romance' => 'Romance', 'communication' => 'Comunic.',
                    'stability' => 'Estabil.', 'intimacy' => 'Intimid.', 'growth' => 'Crecim.', 'tension' => 'Tensión',
                ];
            $pdf->SetTextColor(...$titleColor);
            $pdf->SetFont('dejavusans', 'B', $titleSize);
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, 4.2, $locale === 'en' ? 'Relationship pulses' : 'Pulsos de la relación', 0, 1, 'L');
            $y += 5.2;
            $bits = [];
            foreach (['overall', 'romance', 'communication', 'stability', 'intimacy', 'growth', 'tension'] as $key) {
                if (!isset($scores[$key])) {
                    continue;
                }
                $bits[] = sprintf('%s %d', $labels[$key] ?? $key, (int) round((float) $scores[$key]));
            }
            if ($bits !== []) {
                $pdf->SetTextColor(...$metaColor);
                $pdf->SetFont('dejavusans', '', $bodySize);
                $pdf->SetXY($x, $y);
                $pdf->MultiCell($w, 3.6, implode('  ·  ', $bits), 0, 'L', false, 1);
                $y = (float) $pdf->GetY() + 3.0;
            }
        }

        $aspects = is_array($summary['aspects'] ?? null) ? $summary['aspects'] : [];
        $aspects = array_values(array_filter($aspects, static fn ($row): bool => is_array($row)));
        $remaining = max(40.0, $bottomY - $y);
        $count = count($aspects);
        $lineH = $count > 0 ? min(26.0, max(14.5, $remaining / $count)) : 18.0;

        if ($aspects !== []) {
            $pdf->SetTextColor(...$titleColor);
            $pdf->SetFont('dejavusans', 'B', $titleSize);
            $pdf->SetXY($x, $y);
            $pdf->Cell(
                $w,
                4.2,
                $locale === 'en' ? 'Key aspects between you' : 'Aspectos clave entre ustedes',
                0,
                1,
                'L'
            );
            $y += 5.5;

            foreach ($aspects as $aspect) {
                if ($y > $bottomY - 8) {
                    break;
                }
                $glyph = (string) ($aspect['glyph'] ?? '·');
                $title = (string) ($aspect['title'] ?? '');
                $orb = (string) ($aspect['orb'] ?? '');
                $note = (string) ($aspect['note'] ?? '');

                $nameW = $w * 0.62;
                $metaW = $w - $nameW;
                $pdf->SetTextColor(...$titleColor);
                $pdf->SetFont('dejavusans', 'B', $titleSize);
                $pdf->SetXY($x, $y);
                $pdf->Cell($nameW, 4.0, trim($glyph . '  ' . $title), 0, 0, 'L', false, '', 0, false, 'T', 'M');
                if ($orb !== '') {
                    $pdf->SetTextColor(...$metaColor);
                    $pdf->SetFont('dejavusans', '', $bodySize);
                    $pdf->SetXY($x + $nameW, $y);
                    $pdf->Cell($metaW, 4.0, ($locale === 'en' ? 'Orb ' : 'Orbe ') . $orb, 0, 0, 'R');
                }
                if ($note !== '') {
                    $pdf->SetTextColor(...$noteColor);
                    $pdf->SetFont('dejavusans', '', $noteSize);
                    $pdf->SetXY($x, $y + 4.4);
                    $pdf->MultiCell($w, 3.3, $note, 0, 'L', false, 1);
                }
                $y += $lineH;
            }
        }

        $this->stampContact($pdf, $layout);
        $this->stampSloganFooter($pdf, $layout);
    }

    /**
     * @param array<string, mixed> $layout
     * @param list<PlanetPosition> $bodies
     */
    private function stampCompositePlanets(
        Fpdi $pdf,
        array $layout,
        array $bodies,
        string $locale,
        int $templatePages,
    ): void {
        if ($bodies === []) {
            return;
        }

        $cfg = is_array($layout['planets'] ?? null) ? $layout['planets'] : [];
        $startY = (float) ($cfg['start_y'] ?? 42);
        $bottomY = (float) ($cfg['bottom_y'] ?? 300);
        $x = (float) ($cfg['left_x'] ?? 34);
        $w = (float) ($cfg['width'] ?? 218);
        $titleSize = (float) ($cfg['title_size'] ?? 10);
        $bodySize = (float) ($cfg['body_size'] ?? 9);
        $noteSize = (float) ($cfg['note_size'] ?? 8.5);
        $titleColor = $this->rgb($cfg['title_color'] ?? [28, 24, 68]);
        $metaColor = $this->rgb($cfg['meta_color'] ?? [130, 72, 48]);
        $noteColor = $this->rgb($cfg['note_color'] ?? [48, 44, 62]);
        $headingColor = $this->rgb($cfg['heading_color'] ?? [28, 24, 68]);
        $headings = is_array($cfg['heading'] ?? null) ? $cfg['heading'] : [];
        $subheadings = is_array($cfg['subheading'] ?? null) ? $cfg['subheading'] : [];

        $frames = $this->contentFrames($layout, $templatePages);
        $frame = $frames[count($frames) > 1 ? 1 : 0];
        $this->addTemplatePage($pdf, $frame);
        $this->stampSectionHeading(
            $pdf,
            (string) ($headings[$locale] ?? ($locale === 'en' ? 'Reading the bond' : 'Interpretación del vínculo')),
            $x,
            $w,
            (float) ($cfg['heading_y'] ?? 20),
            (float) ($cfg['heading_size'] ?? 15),
            $headingColor,
        );
        $this->stampSectionHeading(
            $pdf,
            (string) ($subheadings[$locale] ?? ($locale === 'en' ? 'Midpoints' : 'Puntos medios')),
            $x,
            $w,
            (float) ($cfg['subheading_y'] ?? 31),
            (float) ($cfg['subheading_size'] ?? 10.5),
            $metaColor,
        );

        $count = count($bodies);
        $available = max(80.0, $bottomY - $startY);
        $lineH = $count > 0 ? min(28.0, max(17.5, $available / $count)) : 22.0;
        $y = $startY;

        foreach ($bodies as $body) {
            $id = strtolower($body->id);
            $name = PlanetMeanings::bodyName($id, $locale);
            $sign = PlanetMeanings::signName($body->signId, $locale);
            $glyph = PlanetMeanings::BODY_GLYPH[$id] ?? '·';
            $signGlyph = PlanetMeanings::SIGN_GLYPH[strtolower($body->signId)] ?? '';
            $degree = $body->degreeFormatted();
            $rx = $body->retrograde ? ' Rx' : '';
            $note = CompositeMeanings::forBody($body, $locale);

            $nameW = $w * 0.42;
            $metaW = $w - $nameW;
            $pdf->SetTextColor(...$titleColor);
            $pdf->SetFont('dejavusans', 'B', $titleSize);
            $pdf->SetXY($x, $y);
            $pdf->Cell($nameW, 4.2, sprintf('%s  %s', $glyph, $name), 0, 0, 'L', false, '', 0, false, 'T', 'M');

            $pdf->SetTextColor(...$metaColor);
            $pdf->SetFont('dejavusans', '', $bodySize);
            $pdf->SetXY($x + $nameW, $y);
            $pdf->Cell(
                $metaW,
                4.2,
                trim(sprintf('%s %s  %s%s', $signGlyph, $sign, $degree, $rx)),
                0,
                0,
                'R'
            );

            $pdf->SetTextColor(...$noteColor);
            $pdf->SetFont('dejavusans', '', $noteSize);
            $pdf->SetXY($x, $y + 4.8);
            $pdf->MultiCell($w, 3.6, $note, 0, 'L', false, 1);

            $y += $lineH;
        }

        $this->stampContact($pdf, $layout);
        $this->stampSloganFooter($pdf, $layout);
    }

    /**
     * @param array<string, mixed> $layout
     */
    private function stampContact(Fpdi $pdf, array $layout): void
    {
        $cfg = is_array($layout['contact'] ?? null) ? $layout['contact'] : [];
        $x = (float) ($cfg['left_x'] ?? 36);
        $w = (float) ($cfg['width'] ?? 214);
        $y = (float) ($cfg['y'] ?? 308);
        $gap = (float) ($cfg['gap'] ?? 12);
        $size = (float) ($cfg['size'] ?? 10.5);
        $color = $this->rgb($cfg['color'] ?? [110, 62, 48]);
        $gold = $this->rgb($cfg['icon_gold'] ?? [201, 162, 39]);
        $iconSize = (float) ($cfg['icon_size'] ?? 4.2);
        $iconGap = (float) ($cfg['icon_gap'] ?? 2.4);
        $instagram = (string) ($cfg['instagram'] ?? '@astrologica5');
        $email = (string) ($cfg['email'] ?? 'astro.logica.uge@gmail.com');

        $pdf->SetFont('dejavusans', '', $size);
        $this->stampContactLine($pdf, $x, $w, $y, $instagram, $color, $gold, $iconSize, $iconGap, 'instagram');
        $this->stampContactLine($pdf, $x, $w, $y + $gap, $email, $color, $gold, $iconSize, $iconGap, 'email');
    }

    /**
     * @param array{0:int,1:int,2:int} $textColor
     * @param array{0:int,1:int,2:int} $gold
     */
    private function stampContactLine(
        Fpdi $pdf,
        float $x,
        float $w,
        float $y,
        string $text,
        array $textColor,
        array $gold,
        float $iconSize,
        float $iconGap,
        string $glyph,
    ): void {
        $textW = $pdf->GetStringWidth($text);
        $total = $iconSize + $iconGap + $textW;
        $startX = $x + (($w - $total) / 2);
        $iconY = $y + 0.35;

        if ($glyph === 'instagram') {
            $this->drawInstagramGlyph($pdf, $startX, $iconY, $iconSize, $gold);
        } else {
            $this->drawEnvelopeGlyph($pdf, $startX, $iconY, $iconSize, $gold);
        }

        $pdf->SetTextColor(...$textColor);
        $pdf->SetXY($startX + $iconSize + $iconGap, $y);
        $pdf->Cell($textW + 1, 5, $text, 0, 0, 'L');
    }

    /**
     * @param array{0:int,1:int,2:int} $gold
     */
    private function drawInstagramGlyph(Fpdi $pdf, float $x, float $y, float $size, array $gold): void
    {
        $pdf->SetDrawColor(...$gold);
        $pdf->SetLineWidth(0.35);
        $pdf->RoundedRect($x, $y, $size, $size, $size * 0.22, '1111', 'D');
        $cx = $x + ($size / 2);
        $cy = $y + ($size / 2);
        $r = $size * 0.22;
        $pdf->Circle($cx, $cy, $r, 0, 360, 'D');
        $pdf->Circle($x + ($size * 0.72), $y + ($size * 0.28), $size * 0.06, 0, 360, 'F', [], $gold);
    }

    /**
     * @param array{0:int,1:int,2:int} $gold
     */
    private function drawEnvelopeGlyph(Fpdi $pdf, float $x, float $y, float $size, array $gold): void
    {
        $pdf->SetDrawColor(...$gold);
        $pdf->SetLineWidth(0.35);
        $h = $size * 0.72;
        $top = $y + (($size - $h) / 2);
        $pdf->Rect($x, $top, $size, $h, 'D');
        $pdf->Line($x, $top, $x + ($size / 2), $top + ($h * 0.55));
        $pdf->Line($x + $size, $top, $x + ($size / 2), $top + ($h * 0.55));
    }

    /**
     * @param array<string, mixed> $layout
     */
    private function stampSloganFooter(Fpdi $pdf, array $layout): void
    {
        $cfg = is_array($layout['footer'] ?? null) ? $layout['footer'] : [];
        $slogan = (string) ($cfg['slogan'] ?? 'Con los Pies en la Tierra y el Corazón en las Estrellas');
        $brand = (string) ($cfg['brand'] ?? 'Astro-lógica');
        $x = (float) ($cfg['left_x'] ?? 36);
        $w = (float) ($cfg['width'] ?? 214);
        $y = (float) ($cfg['y'] ?? 342);

        $pdf->SetTextColor(...$this->rgb($cfg['brand_color'] ?? [28, 24, 68]));
        $pdf->SetFont('dejavusans', 'B', (float) ($cfg['brand_size'] ?? 8));
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 4, $brand, 0, 0, 'C');

        $pdf->SetTextColor(...$this->rgb($cfg['color'] ?? [90, 78, 64]));
        $pdf->SetFont('dejavusans', 'I', (float) ($cfg['size'] ?? 8.5));
        $pdf->SetXY($x, $y + 5);
        $pdf->Cell($w, 4, $slogan, 0, 0, 'C');
    }

    /**
     * @param array<string, mixed> $cfg
     */
    private function stampChartMissing(Fpdi $pdf, array $cfg, string $locale, float $x, float $y, float $w): void
    {
        $missing = is_array($cfg['missing'] ?? null) ? $cfg['missing'] : [];
        $msg = (string) ($missing[$locale] ?? ($locale === 'en'
            ? 'The chart graphic could not be included in this report.'
            : 'No se pudo incluir el gráfico de la carta en este reporte.'));
        $pdf->SetTextColor(90, 78, 64);
        $pdf->SetFont('dejavusans', '', 12);
        $pdf->SetXY($x, $y + 40);
        $pdf->MultiCell($w, 6, $msg, 0, 'C');
    }

    /**
     * @param array<string, mixed> $layout
     * @return list<int>
     */
    private function contentFrames(array $layout, int $templatePages): array
    {
        $configured = $this->intList($layout['content_pages'] ?? []);
        $frames = [];
        foreach ($configured as $pageNo) {
            if ($pageNo >= 1 && $pageNo <= $templatePages) {
                $frames[] = $pageNo;
            }
        }
        if ($frames === []) {
            $frames[] = $templatePages >= 1 ? $templatePages : 1;
        }

        return array_values(array_unique($frames));
    }

    /**
     * @param mixed $value
     * @return list<int>
     */
    private function intList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            $out[] = (int) $item;
        }

        return $out;
    }

    /**
     * @param array{0:int,1:int,2:int} $color
     */
    private function stampSectionHeading(
        Fpdi $pdf,
        string $text,
        float $x,
        float $w,
        float $y,
        float $size,
        array $color,
    ): void {
        $pdf->SetTextColor(...$color);
        $pdf->SetFont('dejavusans', 'B', $size);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, $size * 0.5, $text, 0, 0, 'L', false, '', 0, false, 'T', 'M');
    }

    private function addTemplatePage(Fpdi $pdf, int $templatePageNumber): void
    {
        $tpl = $pdf->importPage($templatePageNumber);
        $size = $pdf->getTemplateSize($tpl);
        $pdf->AddPage($size['orientation'] ?? 'P', [$size['width'], $size['height']]);
        $pdf->useTemplate($tpl);
    }

    /**
     * @param array<string, mixed> $field
     */
    private function writeField(Fpdi $pdf, array $field, string $text): void
    {
        if ($field === [] || $text === '') {
            return;
        }
        $x = (float) ($field['x'] ?? 20);
        $y = (float) ($field['y'] ?? 20);
        $w = (float) ($field['w'] ?? 170);
        $size = (float) ($field['size'] ?? 12);
        $style = (string) ($field['style'] ?? '');
        $align = strtoupper((string) ($field['align'] ?? 'L'));
        if (!in_array($align, ['L', 'C', 'R'], true)) {
            $align = 'L';
        }
        $color = $this->rgb($field['color'] ?? [40, 40, 40]);

        $pdf->SetTextColor(...$color);
        $pdf->SetFont('dejavusans', $style, $size);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, $size * 0.5, $text, 0, 0, $align, false, '', 0, false, 'T', 'M');
    }

    /**
     * @param array<string, mixed> $person
     */
    private function personLine(array $person, string $fallback, string $locale): string
    {
        $name = trim((string) ($person['name'] ?? '')) ?: ($locale === 'en' ? 'Person ' . $fallback : 'Persona ' . $fallback);
        $y = (int) ($person['year'] ?? 0);
        $m = (int) ($person['month'] ?? 0);
        $d = (int) ($person['day'] ?? 0);
        $date = ($y > 0 && $m > 0 && $d > 0)
            ? sprintf('%02d/%02d/%04d', $d, $m, $y)
            : ($locale === 'en' ? 'date unknown' : 'fecha desconocida');
        $timeKnown = !empty($person['time_known']);
        $time = $timeKnown
            ? sprintf('%02d:%02d', (int) ($person['hour'] ?? 12), (int) ($person['minute'] ?? 0))
            : ($locale === 'en' ? 'time unknown' : 'hora desconocida');

        return $locale === 'en'
            ? sprintf('%s · born %s · %s', $name, $date, $time)
            : sprintf('%s · nac. %s · %s', $name, $date, $time);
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

    /**
     * @param mixed $rgb
     * @return array{0:int,1:int,2:int}
     */
    private function rgb(mixed $rgb): array
    {
        if (!is_array($rgb) || count($rgb) < 3) {
            return [40, 40, 40];
        }

        return [(int) $rgb[0], (int) $rgb[1], (int) $rgb[2]];
    }
}
