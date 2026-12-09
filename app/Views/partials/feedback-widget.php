<?php
/**
 * Site-wide visitor feedback FAB + panel (bugs / suggestions).
 *
 * @var callable(string, array=): string $t
 */
$t = $t ?? static fn (string $key, array $replace = []): string => $key;
?>
<div class="astro-feedback" id="astro-feedback" data-endpoint="/api/feedback">
  <button
    type="button"
    class="astro-feedback-fab"
    id="astro-feedback-fab"
    aria-expanded="false"
    aria-controls="astro-feedback-panel"
    aria-label="<?= htmlspecialchars($t('feedback.fab'), ENT_QUOTES, 'UTF-8') ?>"
    title="<?= htmlspecialchars($t('feedback.fab'), ENT_QUOTES, 'UTF-8') ?>"
  >
    <span class="astro-feedback-fab-glow" aria-hidden="true"></span>
    <span class="astro-feedback-fab-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="22" height="22" fill="none">
        <path d="M5 6.5A2.5 2.5 0 0 1 7.5 4h9A2.5 2.5 0 0 1 19 6.5v6A2.5 2.5 0 0 1 16.5 15H10l-3.8 3.2c-.55.46-1.2.08-1.2-.62V6.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
        <path d="M8.5 9h7M8.5 12h4.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
      </svg>
    </span>
  </button>

  <div class="astro-feedback-backdrop" id="astro-feedback-backdrop" hidden></div>

  <aside
    class="astro-feedback-panel"
    id="astro-feedback-panel"
    role="dialog"
    aria-modal="true"
    aria-labelledby="astro-feedback-title"
    hidden
  >
    <header class="astro-feedback-header">
      <div>
        <h2 class="astro-feedback-title" id="astro-feedback-title"><?= htmlspecialchars($t('feedback.title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="astro-feedback-lead"><?= htmlspecialchars($t('feedback.lead'), ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <button type="button" class="astro-feedback-close" id="astro-feedback-close" aria-label="<?= htmlspecialchars($t('feedback.close'), ENT_QUOTES, 'UTF-8') ?>">×</button>
    </header>

    <form class="astro-feedback-form" id="astro-feedback-form" novalidate>
      <label class="astro-feedback-label" for="astro-feedback-type"><?= htmlspecialchars($t('feedback.type'), ENT_QUOTES, 'UTF-8') ?></label>
      <select class="astro-feedback-input" id="astro-feedback-type" name="type" required>
        <option value="bug"><?= htmlspecialchars($t('feedback.type_bug'), ENT_QUOTES, 'UTF-8') ?></option>
        <option value="suggestion"><?= htmlspecialchars($t('feedback.type_suggestion'), ENT_QUOTES, 'UTF-8') ?></option>
      </select>

      <label class="astro-feedback-label" for="astro-feedback-message"><?= htmlspecialchars($t('feedback.message'), ENT_QUOTES, 'UTF-8') ?></label>
      <textarea
        class="astro-feedback-input astro-feedback-textarea"
        id="astro-feedback-message"
        name="message"
        rows="4"
        maxlength="2000"
        required
        placeholder="<?= htmlspecialchars($t('feedback.message_ph'), ENT_QUOTES, 'UTF-8') ?>"
      ></textarea>

      <label class="astro-feedback-label" for="astro-feedback-email"><?= htmlspecialchars($t('feedback.email'), ENT_QUOTES, 'UTF-8') ?></label>
      <input
        class="astro-feedback-input"
        id="astro-feedback-email"
        name="email"
        type="email"
        maxlength="120"
        autocomplete="email"
        placeholder="<?= htmlspecialchars($t('feedback.email_ph'), ENT_QUOTES, 'UTF-8') ?>"
      >

      <!-- Honeypot: leave empty -->
      <div class="astro-feedback-hp" aria-hidden="true">
        <label for="astro-feedback-website">Website</label>
        <input type="text" id="astro-feedback-website" name="website" tabindex="-1" autocomplete="off">
      </div>

      <p class="astro-feedback-status" id="astro-feedback-status" role="status" aria-live="polite" hidden></p>

      <button type="submit" class="astro-feedback-submit" id="astro-feedback-submit">
        <?= htmlspecialchars($t('feedback.submit'), ENT_QUOTES, 'UTF-8') ?>
      </button>
    </form>
  </aside>
</div>
<script src="/assets/js/feedback.js" defer></script>
