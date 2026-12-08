<?php
/**
 * Shared Chinese zodiac animal illustration (teaser + result).
 *
 * @var string $animalSlug
 * @var string|null $animalLabel
 * @var string $artClass
 */
$animalSlug = preg_replace('/[^a-z]/', '', strtolower((string) ($animalSlug ?? 'dragon'))) ?: 'dragon';
$animalLabel = (string) ($animalLabel ?? $animalSlug);
$artClass = trim((string) ($artClass ?? 'chinese-animal-art'));
$svgPath = dirname(__DIR__, 3) . '/public/assets/img/chinese-zodiac/' . $animalSlug . '.svg';
?>
<figure class="<?= htmlspecialchars($artClass, ENT_QUOTES, 'UTF-8') ?>" data-animal="<?= htmlspecialchars($animalSlug, ENT_QUOTES, 'UTF-8') ?>">
  <div class="chinese-animal-frame" aria-hidden="true">
    <?php if (is_readable($svgPath)): ?>
      <?= file_get_contents($svgPath) ?>
    <?php else: ?>
      <span class="chinese-animal-fallback"><?= htmlspecialchars(mb_strtoupper(mb_substr($animalLabel, 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></span>
    <?php endif; ?>
  </div>
  <figcaption class="visually-hidden"><?= htmlspecialchars($animalLabel, ENT_QUOTES, 'UTF-8') ?></figcaption>
</figure>
