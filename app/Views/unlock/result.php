<?php
/**
 * Secret unlock page for Euge (bank-transfer chat packs).
 *
 * @var string $unlockStatus
 * @var string $unlockMessage
 * @var array<string, mixed>|null $unlockDetail
 * @var bool $unlockShowForm
 * @var string $unlockToken
 * @var string $unlockBookmarkUrl
 * @var string $unlockFullExample
 * @var array<string, mixed> $pack
 * @var callable(string, array=): string $t
 */
$isOk = ($unlockStatus ?? '') === 'ok';
$isForm = ($unlockStatus ?? '') === 'form';
$showForm = !empty($unlockShowForm);
$bookmark = trim((string) ($unlockBookmarkUrl ?? ''));
$fullExample = trim((string) ($unlockFullExample ?? ''));
$token = (string) ($unlockToken ?? '');
$messageClass = $isOk ? 'is-ok' : ($isForm ? 'is-info' : 'is-error');
?>
<section class="content-panel unlock-panel">
  <p class="eyebrow"><?= htmlspecialchars($t('unlock.eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>
  <h1 class="unlock-title"><?= htmlspecialchars($t('unlock.title'), ENT_QUOTES, 'UTF-8') ?></h1>
  <p class="unlock-message <?= $messageClass ?>">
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

  <?php if ($bookmark !== ''): ?>
    <div class="unlock-bookmark">
      <p class="unlock-bookmark-label"><?= htmlspecialchars($t('unlock.bookmark_label'), ENT_QUOTES, 'UTF-8') ?></p>
      <code class="unlock-bookmark-url"><?= htmlspecialchars($bookmark, ENT_QUOTES, 'UTF-8') ?></code>
      <p class="unlock-hint"><?= htmlspecialchars($t('unlock.bookmark_hint'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php if ($fullExample !== ''): ?>
        <p class="unlock-hint"><?= htmlspecialchars($t('unlock.full_url_label'), ENT_QUOTES, 'UTF-8') ?></p>
        <code class="unlock-bookmark-url is-full"><?= htmlspecialchars($fullExample, ENT_QUOTES, 'UTF-8') ?></code>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($showForm && $token !== ''): ?>
    <form class="unlock-form" method="post" action="/desbloquear">
      <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <label class="unlock-form-label" for="unlock-codigo"><?= htmlspecialchars($t('unlock.form_label'), ENT_QUOTES, 'UTF-8') ?></label>
      <div class="unlock-form-row">
        <input
          type="text"
          id="unlock-codigo"
          name="codigo"
          class="unlock-form-input"
          maxlength="12"
          autocomplete="off"
          spellcheck="false"
          required
          placeholder="<?= htmlspecialchars($t('unlock.form_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
        >
        <button type="submit" class="unlock-form-submit"><?= htmlspecialchars($t('unlock.form_submit'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </form>
  <?php endif; ?>

  <p class="unlock-back"><a class="text-link" href="/hoy"><?= htmlspecialchars($t('unlock.back'), ENT_QUOTES, 'UTF-8') ?></a></p>
</section>
