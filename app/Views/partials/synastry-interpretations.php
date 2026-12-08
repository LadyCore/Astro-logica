<?php
/** @var array{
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
 * } $summary */
/** @var string|null $sectionTitle */
/** @var callable(string, array=): string $t */

$summary = $summary ?? ['scores' => [], 'archetype' => null, 'aspects' => []];
$scores = is_array($summary['scores'] ?? null) ? $summary['scores'] : [];
$archetype = is_array($summary['archetype'] ?? null) ? $summary['archetype'] : null;
$aspects = is_array($summary['aspects'] ?? null) ? $summary['aspects'] : [];
$t = $t ?? static fn (string $key, array $replace = []): string => $key;
$sectionTitle = $sectionTitle ?? $t('synastry.interp_title');

if ($scores === [] && $archetype === null && $aspects === []) {
    return;
}

$scoreOrder = ['overall', 'romance', 'communication', 'stability', 'intimacy', 'growth', 'tension'];
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<section class="chart-interp synastry-interp" aria-label="<?= $h($sectionTitle) ?>">
  <header class="chart-interp-head">
    <h2><?= $h($sectionTitle) ?></h2>
    <p><?= $h($t('synastry.interp_lead')) ?></p>
  </header>

  <?php if ($archetype !== null): ?>
    <div class="synastry-archetype">
      <p class="synastry-archetype-label"><?= $h($t('synastry.archetype')) ?></p>
      <h3><?= $h($archetype['label'] ?? '') ?></h3>
      <p><?= $h($archetype['one_liner'] ?? '') ?></p>
    </div>
  <?php endif; ?>

  <?php if ($scores !== []): ?>
    <div class="synastry-scores" aria-label="<?= $h($t('synastry.scores')) ?>">
      <?php foreach ($scoreOrder as $key):
          if (!isset($scores[$key])) {
              continue;
          }
          $value = (int) round((float) $scores[$key]);
          ?>
        <article class="synastry-score<?= $key === 'tension' ? ' is-tension' : '' ?><?= $key === 'overall' ? ' is-overall' : '' ?>">
          <span class="synastry-score-label"><?= $h($t('synastry.score.' . $key)) ?></span>
          <strong class="synastry-score-value"><?= $h((string) $value) ?></strong>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($aspects !== []): ?>
    <h3 class="synastry-aspects-title"><?= $h($t('synastry.aspects_title')) ?></h3>
    <div class="planet-grid planet-grid-primary synastry-aspect-grid" aria-label="<?= $h($t('synastry.aspects_title')) ?>">
      <?php foreach ($aspects as $aspect):
          $polarity = (string) ($aspect['polarity'] ?? '');
          $classes = 'planet-card synastry-aspect-card';
          if ($polarity === 'challenging') {
              $classes .= ' is-challenging';
          } elseif ($polarity === 'supportive') {
              $classes .= ' is-supportive';
          }
          ?>
        <article class="<?= $classes ?>">
          <div class="planet-card-top">
            <span class="planet-glyph"><?= $h($aspect['glyph'] ?? '·') ?></span>
            <h3><?= $h($aspect['title'] ?? '') ?></h3>
          </div>
          <p class="planet-sign">
            <?= $h($t('synastry.orb')) ?> <?= $h($aspect['orb'] ?? '') ?>
          </p>
          <p class="planet-note"><?= $h($aspect['note'] ?? '') ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
