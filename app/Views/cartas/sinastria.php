<?php
/** @var array{a: array<string, mixed>, b: array<string, mixed>} $couple */
/** @var bool $submitted */
/** @var string|null $chartSvg */
/** @var array $summary */
/** @var string|null $error */
/** @var bool $apiReady */
/** @var bool $pdfReady */
/** @var bool $pdfTemplateReady */
/** @var bool $canDownloadPdf */
/** @var callable(string, array=): string $t */
/** @var string $lang */
$mode = 'sinastria';
$summary = $summary ?? ['scores' => [], 'archetype' => null, 'aspects' => []];
$pdfReady = $pdfReady ?? false;
$pdfTemplateReady = $pdfTemplateReady ?? $pdfReady;
$canDownloadPdf = $canDownloadPdf ?? false;
?>
<section class="feature-page">
  <header class="feature-hero">
    <p class="hoy-date"><?= htmlspecialchars($t('synastry.eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>
    <h1 class="hoy-title"><?= htmlspecialchars($t('synastry.title'), ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="hoy-sub"><?= htmlspecialchars($t('synastry.sub'), ENT_QUOTES, 'UTF-8') ?></p>
  </header>

  <?php if (!$apiReady): ?>
    <p class="feature-banner is-warn"><?= htmlspecialchars($t('api.missing'), ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>
  <?php if ($error): ?>
    <p class="feature-banner is-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <div class="feature-layout feature-layout-couple<?= $chartSvg ? ' has-result' : '' ?>">
    <form class="astro-form" method="post" action="/sinastria" id="sinastria-form">
      <h2><?= htmlspecialchars($t('synastry.form_title'), ENT_QUOTES, 'UTF-8') ?></h2>
      <?php require dirname(__DIR__) . '/partials/couple-birth-fields.php'; ?>
      <button type="submit" class="astro-submit"><?= htmlspecialchars($t('synastry.submit'), ENT_QUOTES, 'UTF-8') ?></button>
      <?php if ($pdfReady): ?>
        <button
          type="submit"
          class="astro-submit astro-submit-secondary"
          formaction="/sinastria/pdf"
          formmethod="post"
          <?= $canDownloadPdf ? '' : 'disabled title="' . htmlspecialchars($t('synastry.pdf_need_chart'), ENT_QUOTES, 'UTF-8') . '"' ?>
        ><?= htmlspecialchars($t('synastry.pdf_download'), ENT_QUOTES, 'UTF-8') ?></button>
        <p class="form-hint"><?= htmlspecialchars($t('synastry.pdf_note'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php elseif ($pdfTemplateReady): ?>
        <p class="form-hint"><?= htmlspecialchars($t('synastry.pdf_embed_deps'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php else: ?>
        <p class="form-hint"><?= htmlspecialchars($t('synastry.pdf_missing'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </form>

    <div class="feature-result">
      <?php if ($chartSvg): ?>
        <div class="feature-chart ivory-panel" aria-label="<?= htmlspecialchars($t('synastry.title'), ENT_QUOTES, 'UTF-8') ?>">
          <?= $chartSvg ?>
        </div>
      <?php else: ?>
        <p class="feature-empty"><?= htmlspecialchars($t('synastry.empty'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </div>
  </div>

  <?php
  $sectionTitle = $t('synastry.interp_title');
  require dirname(__DIR__) . '/partials/synastry-interpretations.php';
  require dirname(__DIR__) . '/partials/chat-widget.php';
  ?>
</section>
