<?php
/**
 * Paid products: chat pack +3 and extra personalized horoscope calculation.
 *
 * @var array<string, mixed> $chatPack
 * @var array<string, mixed> $horoscopePack
 * @var callable(string, array=): string $t
 */

$chatPack = is_array($chatPack ?? null) ? $chatPack : [];
$horoscopePack = is_array($horoscopePack ?? null) ? $horoscopePack : [];
$enabled = !empty($chatPack['enabled']);
$email = (string) (($chatPack['contact_email'] ?? null) ?: 'astro.logica.uge@gmail.com');
$queries = (int) ($chatPack['queries'] ?? 3);
$priceUsd = (string) ($chatPack['price_usd'] ?? '1.25');
$priceArs = (string) ($chatPack['price_ars'] ?? '');
$currency = (string) ($chatPack['currency'] ?? 'ARS');
$fxTracks = !empty($chatPack['fx_tracks_oficial']);

$arsFormatted = $priceArs;
if (is_numeric($priceArs) && (float) $priceArs > 0) {
    $arsFormatted = number_format((int) round((float) $priceArs), 0, ',', '.');
}

$amountLine = $t('chat.pack.amount', ['ars' => $arsFormatted, 'currency' => $currency]);
$usdLine = $t('chat.pack.amount_usd', ['usd' => $priceUsd]);
$fxNote = $fxTracks ? $t('chat.pack.fx_note') : '';
$ctaLabel = $enabled ? $t('productos.cta') : $t('productos.unavailable');

$boot = [
    'chat_pack_endpoint' => '/api/chat/pack',
    'horoscope_pack_endpoint' => '/api/horoscope/pack',
    'chat_pack' => $chatPack,
    'horoscope_pack' => $horoscopePack,
    'i18n' => [
        'cta' => $t('productos.cta'),
        'unavailable' => $t('productos.unavailable'),
        'loading' => $t('productos.loading'),
        'error' => $t('productos.error'),
        'name_required' => $t('productos.chat.name_required'),
        'support' => $t('productos.support'),
    ],
];
$linktreeUrl = is_string($linktreeUrl ?? null) && $linktreeUrl !== '' ? $linktreeUrl : null;
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<section class="productos-page" id="productos-root" data-boot="<?= $h(json_encode($boot, JSON_UNESCAPED_UNICODE)) ?>">
  <header class="feature-hero productos-hero">
    <p class="hoy-date"><?= $h($t('productos.eyebrow')) ?></p>
    <h1 class="hoy-title"><?= $h($t('productos.title')) ?></h1>
    <p class="hoy-sub"><?= $h($t('productos.lead')) ?></p>
  </header>

  <p class="productos-price-banner">
    <span class="productos-price-ars"><?= $h($amountLine) ?></span>
    <span class="productos-price-usd"><?= $h($usdLine) ?></span>
    <?php if ($fxNote !== ''): ?>
      <span class="productos-price-fx"><?= $h($fxNote) ?></span>
    <?php endif; ?>
  </p>

  <?php if (!$enabled): ?>
    <p class="productos-unavailable" role="status"><?= $h($t('productos.unavailable')) ?></p>
  <?php endif; ?>

  <div class="productos-grid">
    <article class="productos-card">
      <p class="productos-card-kicker"><?= $h($t('productos.chat.kicker')) ?></p>
      <h2 class="productos-card-title"><?= $h($t('productos.chat.title', ['count' => (string) $queries])) ?></h2>
      <p class="productos-card-lead"><?= $h($t('productos.chat.lead', ['count' => (string) $queries])) ?></p>
      <p class="productos-card-price">
        <?= $h($amountLine) ?>
        ·
        <?= $h($usdLine) ?>
      </p>
      <label class="productos-field" for="productos-chat-name">
        <span><?= $h($t('productos.chat.name')) ?></span>
        <input
          type="text"
          id="productos-chat-name"
          name="person_name"
          maxlength="80"
          autocomplete="name"
          placeholder="<?= $h($t('productos.chat.name_ph')) ?>"
        >
      </label>
      <p class="productos-field-hint"><?= $h($t('productos.chat.name_hint')) ?></p>
      <button
        type="button"
        class="astro-submit productos-cta"
        id="productos-chat-cta"
        data-product="chat"
        <?= $enabled ? '' : 'disabled' ?>
      ><?= $h($ctaLabel) ?></button>
      <p class="productos-card-status" id="productos-chat-status" hidden></p>
      <p class="productos-card-hint"><?= $h($t('productos.chat.hint')) ?></p>
    </article>

    <article class="productos-card">
      <p class="productos-card-kicker"><?= $h($t('productos.horoscope.kicker')) ?></p>
      <h2 class="productos-card-title"><?= $h($t('productos.horoscope.title')) ?></h2>
      <p class="productos-card-lead"><?= $h($t('productos.horoscope.lead')) ?></p>
      <p class="productos-card-price">
        <?= $h($amountLine) ?>
        ·
        <?= $h($usdLine) ?>
      </p>
      <button
        type="button"
        class="astro-submit productos-cta"
        id="productos-horoscope-cta"
        data-product="horoscope"
        <?= $enabled ? '' : 'disabled' ?>
      ><?= $h($ctaLabel) ?></button>
      <p class="productos-card-status" id="productos-horoscope-status" hidden></p>
      <p class="productos-card-hint"><?= $h($t('productos.horoscope.hint')) ?></p>
    </article>
  </div>

  <?php if (!empty($linktreeUrl)): ?>
    <p class="productos-linktree">
      <?= $h($t('productos.linktree.lead')) ?>
      <a
        class="text-link"
        href="<?= $h($linktreeUrl) ?>"
        rel="noopener noreferrer"
        target="_blank"
      ><?= $h($t('productos.linktree.cta')) ?></a>
    </p>
  <?php endif; ?>

  <p class="productos-support">
    <?= $h($t('productos.support', ['email' => $email])) ?>
    <a class="text-link" href="mailto:<?= $h($email) ?>"><?= $h($email) ?></a>
  </p>
</section>

<script src="/assets/js/productos.js" defer></script>
