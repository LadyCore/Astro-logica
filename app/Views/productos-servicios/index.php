<?php
/**
 * Prepared Productos y servicios catalog. Combos stay empty until filled.
 * Pinterest and tarot outbound use the configured clean URLs when present.
 *
 * @var list<array{title: string, lead: string}> $readingCombos
 * @var string|null $pinterestUrl
 * @var string|null $tarotOutboundUrl
 * @var callable(string, array=): string $t
 */

$readingCombos = is_array($readingCombos ?? null) ? $readingCombos : [];
$pinterestUrl = is_string($pinterestUrl ?? null) && $pinterestUrl !== '' ? $pinterestUrl : null;
$tarotOutboundUrl = is_string($tarotOutboundUrl ?? null) && $tarotOutboundUrl !== '' ? $tarotOutboundUrl : null;
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<section class="servicios-page" id="productos-servicios-root">
  <header class="feature-hero servicios-hero">
    <p class="hoy-date"><?= $h($t('servicios.eyebrow')) ?></p>
    <h1 class="hoy-title"><?= $h($t('servicios.title')) ?></h1>
    <p class="hoy-sub"><?= $h($t('servicios.lead')) ?></p>
  </header>

  <div class="servicios-grid">
    <article class="servicios-card" id="servicios-combos">
      <p class="servicios-card-kicker"><?= $h($t('servicios.combos.kicker')) ?></p>
      <h2 class="servicios-card-title"><?= $h($t('servicios.combos.title')) ?></h2>
      <?php if ($readingCombos === []): ?>
        <p class="servicios-slot-empty" data-slot="reading-combos"><?= $h($t('servicios.combos.empty')) ?></p>
      <?php else: ?>
        <ul class="servicios-combo-list">
          <?php foreach ($readingCombos as $combo): ?>
            <li class="servicios-combo-item">
              <h3><?= $h($combo['title'] ?? '') ?></h3>
              <?php if (($combo['lead'] ?? '') !== ''): ?>
                <p><?= $h($combo['lead']) ?></p>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </article>

    <article class="servicios-card" id="servicios-pinterest">
      <p class="servicios-card-kicker"><?= $h($t('servicios.pinterest.kicker')) ?></p>
      <h2 class="servicios-card-title"><?= $h($t('servicios.pinterest.title')) ?></h2>
      <?php if ($pinterestUrl !== null): ?>
        <p class="servicios-slot-empty"><?= $h($t('servicios.pinterest.lead')) ?></p>
      <?php endif; ?>
      <?php if ($pinterestUrl === null): ?>
        <p class="servicios-slot-empty" data-slot="pinterest"><?= $h($t('servicios.pinterest.pending')) ?></p>
        <span class="astro-submit servicios-cta is-disabled" aria-disabled="true"><?= $h($t('servicios.pinterest.disabled')) ?></span>
      <?php else: ?>
        <a
          class="astro-submit servicios-cta"
          data-slot="pinterest"
          href="<?= $h($pinterestUrl) ?>"
          rel="noopener noreferrer"
          target="_blank"
        ><?= $h($t('servicios.pinterest.cta')) ?></a>
      <?php endif; ?>
    </article>

    <article class="servicios-card" id="servicios-tarot">
      <p class="servicios-card-kicker"><?= $h($t('servicios.tarot.kicker')) ?></p>
      <h2 class="servicios-card-title"><?= $h($t('servicios.tarot.title')) ?></h2>
      <?php if ($tarotOutboundUrl !== null): ?>
        <p class="servicios-slot-empty"><?= $h($t('servicios.tarot.lead')) ?></p>
      <?php endif; ?>
      <?php if ($tarotOutboundUrl === null): ?>
        <p class="servicios-slot-empty" data-slot="tarot-outbound"><?= $h($t('servicios.tarot.pending')) ?></p>
        <span class="astro-submit servicios-cta is-disabled" aria-disabled="true"><?= $h($t('servicios.tarot.disabled')) ?></span>
      <?php else: ?>
        <a
          class="astro-submit servicios-cta"
          data-slot="tarot-outbound"
          href="<?= $h($tarotOutboundUrl) ?>"
          rel="noopener noreferrer"
          target="_blank"
        ><?= $h($t('servicios.tarot.cta')) ?></a>
      <?php endif; ?>
    </article>
  </div>

  <p class="servicios-packs-note">
    <?= $h($t('servicios.packs_note')) ?>
    <a class="text-link" href="/productos"><?= $h($t('servicios.packs_link')) ?></a>
  </p>
</section>
