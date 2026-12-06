<?php
/** @var array<string, mixed> $form */
/** @var bool $submitted */
/** @var string|null $chartSvg */
/** @var list<\App\Models\PlanetPosition> $primaryBodies */
/** @var list<\App\Models\PlanetPosition> $secondaryBodies */
/** @var \App\Models\PlanetPosition|null $ascendant */
/** @var string|null $error */
/** @var bool $apiReady */
/** @var bool $pdfReady */
/** @var bool $pdfTemplateReady */
/** @var bool $canDownloadPdf */
/** @var callable(string, array=): string $t */
/** @var string $lang */
$mode = 'revolucion-solar';
$primaryBodies = $primaryBodies ?? [];
$secondaryBodies = $secondaryBodies ?? [];
$ascendant = $ascendant ?? null;
$pdfReady = $pdfReady ?? false;
$pdfTemplateReady = $pdfTemplateReady ?? $pdfReady;
$canDownloadPdf = $canDownloadPdf ?? false;
?>
<section class="feature-page">
  <header class="feature-hero">
    <p class="hoy-date"><?= htmlspecialchars($t('solar.eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>
    <h1 class="hoy-title"><?= htmlspecialchars($t('solar.title'), ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="hoy-sub"><?= htmlspecialchars($t('solar.sub'), ENT_QUOTES, 'UTF-8') ?></p>
  </header>

  <?php if (!$apiReady): ?>
    <p class="feature-banner is-warn"><?= htmlspecialchars($t('api.missing'), ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>
  <?php if ($error): ?>
    <p class="feature-banner is-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <div class="feature-layout<?= $chartSvg ? ' has-result' : '' ?>">
    <form class="astro-form" method="post" action="/revolucion-solar" id="revolucion-solar-form">
      <h2><?= htmlspecialchars($t('solar.form_title'), ENT_QUOTES, 'UTF-8') ?></h2>
      <?php require dirname(__DIR__) . '/partials/birth-fields.php'; ?>
      <button type="submit" class="astro-submit"><?= htmlspecialchars($t('solar.submit'), ENT_QUOTES, 'UTF-8') ?></button>
      <?php if ($pdfReady): ?>
        <button
          type="submit"
          class="astro-submit astro-submit-secondary"
          formaction="/revolucion-solar/pdf"
          formmethod="post"
          <?= $canDownloadPdf ? '' : 'disabled title="' . htmlspecialchars($t('solar.pdf_need_chart'), ENT_QUOTES, 'UTF-8') . '"' ?>
        ><?= htmlspecialchars($t('solar.pdf_download'), ENT_QUOTES, 'UTF-8') ?></button>
      <?php elseif ($pdfTemplateReady): ?>
        <p class="form-hint"><?= htmlspecialchars($t('solar.pdf_embed_deps'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php else: ?>
        <p class="form-hint"><?= htmlspecialchars($t('solar.pdf_missing'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </form>

    <div class="feature-result">
      <?php if ($chartSvg): ?>
        <div class="feature-chart ivory-panel" aria-label="<?= htmlspecialchars($t('solar.title'), ENT_QUOTES, 'UTF-8') ?>">
          <?= $chartSvg ?>
        </div>
        <?php require dirname(__DIR__) . '/partials/chart-ascendant.php'; ?>
      <?php else: ?>
        <p class="feature-empty"><?= htmlspecialchars($t('solar.empty'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </div>
  </div>

  <?php
  $sectionTitle = $t('solar.interp_title');
  require dirname(__DIR__) . '/partials/planet-interpretations.php';
  require dirname(__DIR__) . '/partials/chat-widget.php';
  ?>
</section>
