<?php
/**
 * Admin page: Activar pack de consultas (Euge only — emergency fallback).
 *
 * @var bool $adminAuthed
 * @var string $adminStatus
 * @var string $adminMessage
 * @var array<string, mixed>|null $adminDetail
 * @var string $adminBookmarkUrl
 * @var array<string, mixed> $pack
 * @var callable(string, array=): string $t
 */
$authed = !empty($adminAuthed);
$status = (string) ($adminStatus ?? '');
$message = (string) ($adminMessage ?? '');
$detail = is_array($adminDetail ?? null) ? $adminDetail : null;
$bookmark = trim((string) ($adminBookmarkUrl ?? ''));
$queries = (int) ($pack['queries'] ?? 3);
$messageClass = match ($status) {
    'ok' => 'is-ok',
    'ready', 'login' => 'is-info',
    default => 'is-error',
};
?>
<section class="content-panel unlock-panel admin-unlock-panel">
  <p class="eyebrow"><?= htmlspecialchars($t('admin.unlock.eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>
  <h1 class="unlock-title"><?= htmlspecialchars($t('admin.unlock.title'), ENT_QUOTES, 'UTF-8') ?></h1>

  <?php if ($message !== ''): ?>
    <p class="unlock-message <?= $messageClass ?>">
      <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
    </p>
  <?php endif; ?>

  <?php if (!$authed): ?>
    <form class="unlock-form admin-unlock-login" method="post" action="/admin/desbloquear">
      <input type="hidden" name="action" value="login">
      <label class="unlock-form-label" for="admin-unlock-token"><?= htmlspecialchars($t('admin.unlock.login_label'), ENT_QUOTES, 'UTF-8') ?></label>
      <div class="unlock-form-row">
        <input
          type="password"
          id="admin-unlock-token"
          name="token"
          class="unlock-form-input"
          required
          autocomplete="current-password"
          placeholder="<?= htmlspecialchars($t('admin.unlock.login_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
        >
        <button type="submit" class="unlock-form-submit"><?= htmlspecialchars($t('admin.unlock.login_submit'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
      <p class="unlock-hint"><?= htmlspecialchars($t('admin.unlock.login_hint'), ENT_QUOTES, 'UTF-8') ?></p>
    </form>
  <?php else: ?>
    <?php if ($detail !== null): ?>
      <dl class="unlock-meta">
        <?php if (!empty($detail['payment_id'])): ?>
          <div>
            <dt><?= htmlspecialchars($t('admin.unlock.meta_payment'), ENT_QUOTES, 'UTF-8') ?></dt>
            <dd><code><?= htmlspecialchars((string) $detail['payment_id'], ENT_QUOTES, 'UTF-8') ?></code></dd>
          </div>
        <?php elseif (!empty($detail['code'])): ?>
          <div>
            <dt><?= htmlspecialchars($t('admin.unlock.meta_code'), ENT_QUOTES, 'UTF-8') ?></dt>
            <dd><code><?= htmlspecialchars((string) $detail['code'], ENT_QUOTES, 'UTF-8') ?></code></dd>
          </div>
        <?php endif; ?>
        <div>
          <dt><?= htmlspecialchars($t('admin.unlock.meta_person'), ENT_QUOTES, 'UTF-8') ?></dt>
          <dd><?= htmlspecialchars((string) ($detail['person_key'] ?? 'anon'), ENT_QUOTES, 'UTF-8') ?></dd>
        </div>
        <div>
          <dt><?= htmlspecialchars($t('admin.unlock.meta_queries'), ENT_QUOTES, 'UTF-8') ?></dt>
          <dd>+<?= (int) ($detail['pack_queries'] ?? $queries) ?></dd>
        </div>
      </dl>
      <p class="unlock-hint"><?= htmlspecialchars($t('admin.unlock.hint_refresh'), ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form class="unlock-form admin-unlock-activate" method="post" action="/admin/desbloquear">
      <input type="hidden" name="action" value="activate">
      <label class="unlock-form-label" for="admin-unlock-persona"><?= htmlspecialchars($t('admin.unlock.form_label'), ENT_QUOTES, 'UTF-8') ?></label>
      <div class="unlock-form-row">
        <input
          type="text"
          id="admin-unlock-persona"
          name="persona"
          class="unlock-form-input"
          maxlength="80"
          autocomplete="off"
          spellcheck="false"
          required
          autofocus
          placeholder="<?= htmlspecialchars($t('admin.unlock.form_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
        >
        <button type="submit" class="unlock-form-submit"><?= htmlspecialchars($t('admin.unlock.form_submit'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
      <p class="unlock-hint"><?= htmlspecialchars($t('admin.unlock.form_hint'), ENT_QUOTES, 'UTF-8') ?></p>
    </form>

    <?php if ($bookmark !== ''): ?>
      <div class="unlock-bookmark">
        <p class="unlock-bookmark-label"><?= htmlspecialchars($t('admin.unlock.bookmark_label'), ENT_QUOTES, 'UTF-8') ?></p>
        <code class="unlock-bookmark-url"><?= htmlspecialchars($bookmark, ENT_QUOTES, 'UTF-8') ?></code>
        <p class="unlock-hint"><?= htmlspecialchars($t('admin.unlock.bookmark_hint'), ENT_QUOTES, 'UTF-8') ?></p>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <p class="unlock-back"><a class="text-link" href="/hoy"><?= htmlspecialchars($t('admin.unlock.back'), ENT_QUOTES, 'UTF-8') ?></a></p>
</section>
