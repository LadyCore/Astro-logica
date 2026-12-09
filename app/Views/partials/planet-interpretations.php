<?php
/** @var list<\App\Models\PlanetPosition> $primaryBodies */
/** @var list<\App\Models\PlanetPosition> $secondaryBodies */
/** @var string|null $sectionTitle */
/** @var string $lang */
/** @var callable(string, array=): string $t */
/** @var null|callable(\App\Models\PlanetPosition, string): string $noteForBody */

use App\Support\PlanetMeanings;

$primaryBodies = $primaryBodies ?? [];
$secondaryBodies = $secondaryBodies ?? [];
$lang = $lang ?? 'es';
$t = $t ?? static fn (string $key, array $replace = []): string => $key;
$sectionTitle = $sectionTitle ?? $t('interp.default_title');
$interpLead = $interpLeadOverride ?? $t('interp.lead');
$noteForBody = $noteForBody ?? static fn (\App\Models\PlanetPosition $body, string $locale): string => PlanetMeanings::forBody($body, $locale);

if ($primaryBodies === [] && $secondaryBodies === []) {
    return;
}

$outerIds = array_fill_keys(PlanetMeanings::SECONDARY_IDS, true);
// One dense 3-column flow (Asc + Sol→Plutón) — avoids lone Jupiter/Pluto rows
// from splitting primary vs outer into two grids.
$allBodies = array_merge($primaryBodies, $secondaryBodies);

$renderCard = static function (\App\Models\PlanetPosition $body) use ($lang, $outerIds, $noteForBody): void {
    $bid = strtolower($body->id);
    $sid = strtolower($body->signId);
    $name = PlanetMeanings::bodyName($bid, $lang);
    $signName = PlanetMeanings::signName($sid, $lang);
    $note = $noteForBody($body, $lang);
    $isAngle = $bid === 'asc';
    $isOuter = isset($outerIds[$bid]);
    $classes = 'planet-card';
    if ($isAngle) {
        $classes .= ' is-angle';
    }
    if ($isOuter) {
        $classes .= ' is-outer';
    }
    ?>
    <article class="<?= $classes ?>">
      <div class="planet-card-top">
        <span class="planet-glyph<?= $isAngle ? ' is-asc' : '' ?>"><?= PlanetMeanings::BODY_GLYPH[$bid] ?? '·' ?></span>
        <h3><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></h3>
      </div>
      <p class="planet-sign">
        <span class="sign-glyph"><?= PlanetMeanings::SIGN_GLYPH[$sid] ?? '' ?></span>
        <?= htmlspecialchars($signName, ENT_QUOTES, 'UTF-8') ?>
        <?php if ($body->retrograde): ?><span class="rx">Rx</span><?php endif; ?>
      </p>
      <p class="planet-degree"><?= htmlspecialchars($body->degreeFormatted(), ENT_QUOTES, 'UTF-8') ?></p>
      <p class="planet-note"><?= htmlspecialchars($note, ENT_QUOTES, 'UTF-8') ?></p>
    </article>
    <?php
};
?>
<section class="chart-interp" aria-label="<?= htmlspecialchars($sectionTitle, ENT_QUOTES, 'UTF-8') ?>">
  <header class="chart-interp-head">
    <h2><?= htmlspecialchars($sectionTitle, ENT_QUOTES, 'UTF-8') ?></h2>
    <p><?= htmlspecialchars($interpLead, ENT_QUOTES, 'UTF-8') ?></p>
  </header>

  <div class="planet-grid planet-grid-primary" aria-label="<?= htmlspecialchars($t('interp.primary'), ENT_QUOTES, 'UTF-8') ?>">
    <?php foreach ($allBodies as $body) { $renderCard($body); } ?>
  </div>
</section>
