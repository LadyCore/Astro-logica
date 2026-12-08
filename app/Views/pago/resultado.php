<?php
/**
 * Mercado Pago return page after Checkout Pro.
 *
 * @var string $pagoStatus
 * @var string $pagoTitle
 * @var string $pagoLead
 * @var string $pagoHint
 * @var array<string, mixed> $pack
 * @var callable(string, array=): string $t
 */
$status = (string) ($pagoStatus ?? 'pending');
$titleText = (string) ($pagoTitle ?? '');
$leadText = (string) ($pagoLead ?? '');
$hintText = (string) ($pagoHint ?? '');
$eyebrowText = (string) ($pagoEyebrow ?? $t('pago.result.eyebrow'));
$product = (string) ($pagoProduct ?? 'chat_pack');
$email = (string) (($pack['contact_email'] ?? null) ?: 'astro.logica.uge@gmail.com');
$statusClass = match ($status) {
    'success' => 'is-ok',
    'failure' => 'is-error',
    default => 'is-info',
};
$backPrimaryHref = $product === 'personalized_horoscope' ? '/horoscopo-personalizado' : '/carta-astral';
$backPrimaryLabel = $product === 'personalized_horoscope'
    ? $t('pago.result.back_horoscope')
    : $t('pago.result.back_carta');
?>
<section class="content-panel unlock-panel pago-result-panel">
  <p class="eyebrow"><?= htmlspecialchars($eyebrowText, ENT_QUOTES, 'UTF-8') ?></p>
  <h1 class="unlock-title"><?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?></h1>
  <p class="unlock-message <?= $statusClass ?>">
    <?= htmlspecialchars($leadText, ENT_QUOTES, 'UTF-8') ?>
  </p>
  <p class="unlock-hint"><?= htmlspecialchars($hintText, ENT_QUOTES, 'UTF-8') ?></p>
  <p class="unlock-hint">
    <?= htmlspecialchars($t('pago.result.support', ['email' => $email]), ENT_QUOTES, 'UTF-8') ?>
  </p>
  <p class="unlock-back">
    <a class="text-link" href="<?= htmlspecialchars($backPrimaryHref, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($backPrimaryLabel, ENT_QUOTES, 'UTF-8') ?></a>
    ·
    <a class="text-link" href="/hoy"><?= htmlspecialchars($t('pago.result.back_hoy'), ENT_QUOTES, 'UTF-8') ?></a>
  </p>
</section>
