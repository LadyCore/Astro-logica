<?php
/**
 * Shared Chinese zodiac animal illustration (teaser + result).
 * Uses Euge’s JPEG art (circle + navy already in the asset).
 *
 * @var string $animalSlug
 * @var string|null $animalLabel
 * @var string $artClass
 */

use App\Support\ChineseZodiac;

$animalSlug = ChineseZodiac::animalSlug((string) ($animalSlug ?? 'dragon'));
$animalLabel = (string) ($animalLabel ?? ChineseZodiac::animalName($animalSlug));
$artClass = trim((string) ($artClass ?? 'chinese-animal-art'));
$artUrl = ChineseZodiac::animalArtUrl($animalSlug);
$artPath = ChineseZodiac::animalArtPath($animalSlug);
$hasArt = is_readable($artPath);
?>
<figure class="<?= htmlspecialchars($artClass, ENT_QUOTES, 'UTF-8') ?>" data-animal="<?= htmlspecialchars($animalSlug, ENT_QUOTES, 'UTF-8') ?>">
  <div class="chinese-animal-frame" aria-hidden="true">
    <?php if ($hasArt): ?>
      <img
        class="chinese-animal-img"
        src="<?= htmlspecialchars($artUrl, ENT_QUOTES, 'UTF-8') ?>"
        alt=""
        width="1024"
        height="1024"
        decoding="async"
        loading="lazy"
      >
    <?php else: ?>
      <span class="chinese-animal-fallback"><?= htmlspecialchars(mb_strtoupper(mb_substr($animalLabel, 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></span>
    <?php endif; ?>
  </div>
  <figcaption class="visually-hidden"><?= htmlspecialchars($animalLabel, ENT_QUOTES, 'UTF-8') ?></figcaption>
</figure>
