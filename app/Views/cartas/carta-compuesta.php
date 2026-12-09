<?php
/** @var array{a: array<string, mixed>, b: array<string, mixed>} $couple */
/** @var bool $submitted */
/** @var string|null $chartSvg */
/** @var list<\App\Models\PlanetPosition> $primaryBodies */
/** @var list<\App\Models\PlanetPosition> $secondaryBodies */
/** @var string|null $error */
/** @var bool $apiReady */
/** @var bool $pdfReady */
/** @var bool $pdfTemplateReady */
/** @var bool $canDownloadPdf */
/** @var callable(string, array=): string $t */
/** @var string $lang */
$mode = 'carta-compuesta';
$primaryBodies = $primaryBodies ?? [];
$secondaryBodies = $secondaryBodies ?? [];
$pdfReady = $pdfReady ?? false;
$pdfTemplateReady = $pdfTemplateReady ?? $pdfReady;
$canDownloadPdf = $canDownloadPdf ?? false;
?>
<section class="feature-page">
  <header class="feature-hero">
    <p class="hoy-date"><?= htmlspecialchars($t('composite.eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>
    <h1 class="hoy-title"><?= htmlspecialchars($t('composite.title'), ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="hoy-sub"><?= htmlspecialchars($t('composite.sub'), ENT_QUOTES, 'UTF-8') ?></p>
  </header>

  <?php if (!$apiReady): ?>
    <p class="feature-banner is-warn"><?= htmlspecialchars($t('api.missing'), ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>
  <?php if ($error): ?>
    <p class="feature-banner is-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <div class="feature-layout feature-layout-couple<?= $chartSvg ? ' has-result' : '' ?>">
    <form class="astro-form" method="post" action="/carta-compuesta" id="carta-compuesta-form">
      <h2><?= htmlspecialchars($t('composite.form_title'), ENT_QUOTES, 'UTF-8') ?></h2>
      <?php require dirname(__DIR__) . '/partials/couple-birth-fields.php'; ?>
      <button type="submit" class="astro-submit"><?= htmlspecialchars($t('composite.submit'), ENT_QUOTES, 'UTF-8') ?></button>
      <?php if ($pdfReady): ?>
        <button
          type="submit"
          class="astro-submit astro-submit-secondary"
          formaction="/carta-compuesta/pdf"
          formmethod="post"
          <?= $canDownloadPdf ? '' : 'disabled title="' . htmlspecialchars($t('composite.pdf_need_chart'), ENT_QUOTES, 'UTF-8') . '"' ?>
        ><?= htmlspecialchars($t('composite.pdf_download'), ENT_QUOTES, 'UTF-8') ?></button>
        <p class="form-hint"><?= htmlspecialchars($t('composite.pdf_note'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php elseif ($pdfTemplateReady): ?>
        <p class="form-hint"><?= htmlspecialchars($t('composite.pdf_embed_deps'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php else: ?>
        <p class="form-hint"><?= htmlspecialchars($t('composite.pdf_missing'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </form>

    <div class="feature-result">
      <?php if ($chartSvg): ?>
        <div class="feature-chart ivory-panel" aria-label="<?= htmlspecialchars($t('composite.title'), ENT_QUOTES, 'UTF-8') ?>">
          <?= $chartSvg ?>
        </div>
      <?php else: ?>
        <p class="feature-empty"><?= htmlspecialchars($t('composite.empty'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </div>
  </div>

  <?php
  $sectionTitle = $t('composite.interp_title');
  // Reuse natal-style Asc→Plutón grid for midpoint bodies of the bond.
  $interpLeadOverride = $t('composite.interp_lead');
  $noteForBody = static fn (\App\Models\PlanetPosition $body, string $locale): string =>
      \App\Support\CompositeMeanings::forBody($body, $locale);
  require dirname(__DIR__) . '/partials/planet-interpretations.php';
  require dirname(__DIR__) . '/partials/chat-widget.php';
  ?>
</section>
