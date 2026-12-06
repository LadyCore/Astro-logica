<?php
/** @var \App\Models\PlanetPosition|null $ascendant */
/** @var string $lang */
/** @var callable(string, array=): string $t */

use App\Support\PlanetMeanings;

$ascendant = $ascendant ?? null;
$lang = $lang ?? 'es';
$t = $t ?? static fn (string $key, array $replace = []): string => $key;

if ($ascendant === null) {
    return;
}

$sid = strtolower($ascendant->signId);
$signName = PlanetMeanings::signName($sid, $lang);
$label = $t('chart.ascendant');
?>
<p class="chart-ascendant" aria-label="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>">
  <span class="chart-ascendant-label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
  <span class="chart-ascendant-value">
    <span class="sign-glyph" aria-hidden="true"><?= PlanetMeanings::SIGN_GLYPH[$sid] ?? '' ?></span>
    <?= htmlspecialchars($signName, ENT_QUOTES, 'UTF-8') ?>
    <span class="chart-ascendant-degree"><?= htmlspecialchars($ascendant->degreeFormatted(), ENT_QUOTES, 'UTF-8') ?></span>
  </span>
</p>
