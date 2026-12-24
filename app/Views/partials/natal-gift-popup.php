<?php
/** @var array{win_id?:string, claim_token?:string, kinds?:list<string>, preview?:bool, month?:string}|null $gift */
/** @var callable(string, array=): string $t */
$gift = is_array($gift ?? null) ? $gift : null;
$t = $t ?? static fn (string $key, array $replace = []): string => $key;
if ($gift === null || empty($gift['claim_token'])) {
    return;
}
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$preview = !empty($gift['preview']);
?>
<div id="natal-gift-root" class="astro-notice natal-gift" data-preview="<?= $preview ? '1' : '0' ?>">
  <div class="astro-notice-backdrop" id="natal-gift-backdrop" tabindex="-1"></div>
  <div
    class="astro-notice-dialog natal-gift-dialog"
    id="natal-gift-dialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="natal-gift-title"
  >
    <button
      type="button"
      class="astro-notice-close"
      id="natal-gift-close"
      aria-label="<?= $h($t('gift.close')) ?>"
    >
      <span aria-hidden="true">×</span>
    </button>
    <p class="natal-gift-kicker"><?= $h($t('gift.kicker')) ?></p>
    <h2 class="astro-notice-title" id="natal-gift-title"><?= $h($t('gift.title')) ?></h2>
    <p class="astro-notice-lead" id="natal-gift-lead"><?= $h($t('gift.lead')) ?></p>
    <?php if ($preview): ?>
      <p class="natal-gift-preview"><?= $h($t('gift.preview_note')) ?></p>
    <?php endif; ?>
    <form
      class="natal-gift-form"
      id="natal-gift-form"
      novalidate
      data-error-email="<?= $h($t('gift.error_email')) ?>"
      data-error="<?= $h($t('gift.error')) ?>"
    >
      <input type="hidden" name="claim_token" id="natal-gift-token" value="<?= $h($gift['claim_token']) ?>">
      <label class="astro-field natal-gift-field">
        <span><?= $h($t('gift.email')) ?></span>
        <input
          type="email"
          name="email"
          id="natal-gift-email"
          maxlength="120"
          autocomplete="email"
          required
          placeholder="<?= $h($t('gift.email_ph')) ?>"
        >
      </label>
      <p class="natal-gift-status" id="natal-gift-status" hidden></p>
      <button type="submit" class="astro-notice-cta" id="natal-gift-submit"><?= $h($t('gift.submit')) ?></button>
      <button type="button" class="natal-gift-skip" id="natal-gift-skip"><?= $h($t('gift.skip')) ?></button>
    </form>
  </div>
</div>
<div id="natal-gift-confirm-root" class="astro-notice natal-gift natal-gift-confirm" hidden>
  <div class="astro-notice-backdrop" id="natal-gift-confirm-backdrop" tabindex="-1"></div>
  <div
    class="astro-notice-dialog natal-gift-dialog"
    id="natal-gift-confirm-dialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="natal-gift-confirm-title"
  >
    <h2 class="astro-notice-title" id="natal-gift-confirm-title"><?= $h($t('gift.confirm')) ?></h2>
    <div class="natal-gift-confirm-actions">
      <button type="button" class="astro-notice-cta" id="natal-gift-confirm-yes"><?= $h($t('gift.confirm_yes')) ?></button>
      <button type="button" class="astro-notice-cta natal-gift-confirm-no" id="natal-gift-confirm-no"><?= $h($t('gift.confirm_no')) ?></button>
    </div>
  </div>
</div>
<script src="/assets/js/natal-gift.js" defer></script>
<script>
  document.body.classList.add('has-astro-notice');
</script>
