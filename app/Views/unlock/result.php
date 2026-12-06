<?php
/**
 * Secret unlock confirmation for Euge (bank-transfer chat packs).
 *
 * @var string $unlockStatus
 * @var string $unlockMessage
 * @var array<string, mixed>|null $unlockDetail
 * @var array<string, mixed> $pack
 * @var callable(string, array=): string $t
 */
$isOk = ($unlockStatus ?? '') === 'ok';
?>
<section class="content-panel unlock-panel">
  <p class="eyebrow"><?= htmlspecialchars($t('unlock.eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>
  <h1 class="unlock-title"><?= htmlspecialchars($t('unlock.title'), ENT_QUOTES, 'UTF-8') ?></h1>
  <p class="unlock-message <?= $isOk ? 'is-ok' : 'is-error' ?>">
    <?= htmlspecialchars((string) $unlockMessage, ENT_QUOTES, 'UTF-8') ?>
  </p>
  <?php if ($isOk && is_array($unlockDetail ?? null)): ?>
    <dl class="unlock-meta">
      <div>
        <dt><?= htmlspecialchars($t('unlock.meta_code'), ENT_QUOTES, 'UTF-8') ?></dt>
        <dd><code><?= htmlspecialchars((string) ($unlockDetail['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></dd>
      </div>
      <div>
        <dt><?= htmlspecialchars($t('unlock.meta_person'), ENT_QUOTES, 'UTF-8') ?></dt>
        <dd><?= htmlspecialchars((string) ($unlockDetail['person_key'] ?? 'anon'), ENT_QUOTES, 'UTF-8') ?></dd>
      </div>
      <div>
        <dt><?= htmlspecialchars($t('unlock.meta_queries'), ENT_QUOTES, 'UTF-8') ?></dt>
        <dd>+<?= (int) ($unlockDetail['pack_queries'] ?? $pack['queries'] ?? 3) ?></dd>
      </div>
    </dl>
    <p class="unlock-hint"><?= htmlspecialchars($t('unlock.hint_refresh'), ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>
  <p class="unlock-back"><a class="text-link" href="/hoy"><?= htmlspecialchars($t('unlock.back'), ENT_QUOTES, 'UTF-8') ?></a></p>
</section>
