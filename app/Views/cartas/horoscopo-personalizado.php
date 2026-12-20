<?php
/** @var array<string, mixed> $form */
/** @var bool $submitted */
/** @var array<string, mixed>|null $horoscope */
/** @var array<string, mixed>|null $period */
/** @var list<array<string, mixed>> $days */
/** @var string|null $error */
/** @var bool $payRequired */
/** @var array<string, mixed> $quota */
/** @var array<string, mixed> $pack */
/** @var bool $apiReady */
/** @var string $fingerprint */
/** @var callable(string, array=): string $t */
/** @var string $lang */

$content = is_array($horoscope['content'] ?? null) ? $horoscope['content'] : [];
$scores = is_array($horoscope['scores'] ?? null) ? $horoscope['scores'] : [];
$lucky = is_array($horoscope['lucky'] ?? null) ? $horoscope['lucky'] : [];
$personal = is_array($horoscope['personal'] ?? null) ? $horoscope['personal'] : [];
$days = is_array($days ?? null) ? $days : [];
$period = is_array($period ?? null) ? $period : (is_array($horoscope['period'] ?? null) ? $horoscope['period'] : null);
$overview = (string) (
    $content['weekly_summary']
    ?? $content['text']
    ?? $content['overview']
    ?? ''
);
$theme = (string) ($content['theme'] ?? '');
$keywords = is_array($content['keywords'] ?? null) ? $content['keywords'] : [];
$insights = is_array($content['supporting_insights'] ?? null) ? $content['supporting_insights'] : [];
$focusAreas = is_array($personal['focus_areas'] ?? null) ? $personal['focus_areas'] : [];
$sign = strtolower((string) ($horoscope['sign'] ?? ''));
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$lang = $lang ?? 'es';
$mode = 'horoscope-personal';
$remaining = (int) ($quota['remaining'] ?? 0);
$free = (int) ($quota['free'] ?? 1);

$periodLabel = '';
if (is_array($period) && !empty($period['start']) && !empty($period['end'])) {
    $periodLabel = (string) $period['start'] . ' → ' . (string) $period['end'];
}

$boot = [
    'pack_endpoint' => '/api/horoscope/pack',
    'quota_endpoint' => '/api/horoscope/quota',
    'pay_required' => (bool) $payRequired,
    'quota' => [
        'used' => (int) ($quota['used'] ?? 0),
        'remaining' => $remaining,
        'limit' => (int) ($quota['limit'] ?? 1),
        'bonus' => (int) ($quota['bonus'] ?? 0),
        'free' => $free,
        'device_key' => (string) ($quota['device_key'] ?? ''),
    ],
    'pack' => $pack,
    'i18n' => [
        'title' => $t('horoscope.personal.pack.title'),
        'lead' => $t('horoscope.personal.pack.lead'),
        'amount' => $t('chat.pack.amount', [
            'ars' => (string) ($pack['price_ars'] ?? ''),
            'currency' => (string) ($pack['currency'] ?? 'ARS'),
        ]),
        'amount_usd' => $t('chat.pack.amount_usd', ['usd' => (string) ($pack['price_usd'] ?? '1.25')]),
        'fx_note' => $t('chat.pack.fx_note'),
        'cta' => $t('horoscope.personal.pack.cta'),
        'hint' => $t('horoscope.personal.pack.hint', [
            'email' => (string) ($pack['contact_email'] ?? 'astro.logica.uge@gmail.com'),
        ]),
        'unavailable' => $t('horoscope.personal.pack.unavailable'),
        'loading' => $t('horoscope.personal.pack.loading'),
        'error' => $t('horoscope.personal.pack.error'),
        'close' => $t('chat.notice.close'),
        'remaining' => $t('horoscope.personal.remaining', ['count' => (string) $remaining]),
    ],
];
?>
<section
  class="feature-page"
  id="horoscope-personal-root"
  data-boot="<?= $h(json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP)) ?>"
>
  <header class="feature-hero">
    <p class="hoy-date"><?= $h($t('horoscope.personal.eyebrow')) ?></p>
    <h1 class="hoy-title"><?= $h($t('horoscope.personal.title')) ?></h1>
    <p class="hoy-sub"><?= $h($t('horoscope.personal.sub')) ?></p>
    <p class="hoy-sub horoscope-quota-line" id="horoscope-quota-line">
      <?= $h($t('horoscope.personal.remaining', ['count' => (string) $remaining])) ?>
    </p>
  </header>

  <?php if (!$apiReady): ?>
    <p class="feature-banner is-warn"><?= $h($t('api.missing')) ?></p>
  <?php endif; ?>
  <?php if ($error): ?>
    <p class="feature-banner is-error"><?= $h($error) ?></p>
  <?php endif; ?>

  <form class="astro-form" method="post" action="/horoscopo-personalizado" id="horoscope-personal-form">
    <h2><?= $h($t('horoscope.personal.form_title')) ?></h2>
    <p class="form-hint"><?= $h($t('horoscope.personal.form_hint')) ?></p>
    <input type="hidden" name="fingerprint" id="horoscope-fingerprint" value="<?= $h($fingerprint) ?>">
    <?php require dirname(__DIR__) . '/partials/birth-fields.php'; ?>
    <button type="submit" class="astro-submit"><?= $h($t('horoscope.personal.submit')) ?></button>
  </form>

  <?php if (is_array($horoscope)): ?>
    <div class="horoscope-result">
      <div class="horoscope-head">
        <p class="hoy-date"><?= $h($periodLabel !== '' ? strtoupper($periodLabel) : $t('horoscope.week_label')) ?></p>
        <h2>
          <?= $h($t('horoscope.personal.result_title')) ?>
          <?php if ($sign !== ''): ?>
            · <?= $h(\App\Support\PlanetMeanings::signName($sign, $lang)) ?>
            <?= \App\Support\PlanetMeanings::SIGN_GLYPH[$sign] ?? '' ?>
          <?php endif; ?>
        </h2>
        <?php if ($theme !== ''): ?>
          <p class="hoy-sub"><?= $h($t('horoscope.theme', ['theme' => $theme])) ?></p>
        <?php endif; ?>
      </div>

      <?php if ($scores !== []): ?>
        <div class="score-grid" aria-label="scores">
          <?php foreach (['overall', 'love', 'career', 'money', 'health'] as $key):
            if (!isset($scores[$key])) continue;
            $val = (int) $scores[$key];
            ?>
            <article class="score-card">
              <p class="score-label"><?= $h($t('horoscope.score.' . $key)) ?></p>
              <p class="score-value"><?= $val ?></p>
              <div class="score-bar" aria-hidden="true"><span style="width: <?= max(0, min(100, $val)) ?>%"></span></div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($overview !== ''): ?>
        <article class="horoscope-block">
          <h3><?= $h($t('horoscope.overview')) ?></h3>
          <p><?= nl2br($h($overview)) ?></p>
        </article>
      <?php endif; ?>

      <?php if ($focusAreas !== []): ?>
        <p class="lucky-line"><?= $h($t('horoscope.personal.focus')) ?>: <?= $h(implode(' · ', array_map('strval', $focusAreas))) ?></p>
      <?php endif; ?>

      <?php if ($keywords !== []): ?>
        <p class="lucky-line"><?= $h(implode(' · ', array_map('strval', $keywords))) ?></p>
      <?php endif; ?>

      <?php if ($insights !== []): ?>
        <div class="horoscope-columns">
          <?php foreach ($insights as $insight):
            if (!is_string($insight) || $insight === '') continue;
            ?>
            <article class="horoscope-block">
              <h3><?= $h($t('horoscope.insight')) ?></h3>
              <p><?= nl2br($h($insight)) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($days !== []): ?>
        <div class="weekly-days">
          <h3 class="weekly-days-title"><?= $h($t('horoscope.days_title')) ?></h3>
          <div class="weekly-days-grid">
            <?php foreach ($days as $day):
              if (!is_array($day)) continue;
              $dayContent = is_array($day['content'] ?? null) ? $day['content'] : [];
              $dayText = (string) ($dayContent['text'] ?? '');
              $dayScores = is_array($day['scores'] ?? null) ? $day['scores'] : [];
              $weekday = (string) ($day['weekday_label'] ?? $day['weekday'] ?? '');
              $date = (string) ($day['date'] ?? '');
              ?>
              <article class="weekly-day-card">
                <header class="weekly-day-head">
                  <p class="weekly-day-name"><?= $h($weekday !== '' ? $weekday : $date) ?></p>
                  <?php if ($date !== '' && $weekday !== ''): ?>
                    <p class="weekly-day-date"><?= $h($date) ?></p>
                  <?php endif; ?>
                </header>
                <?php if (isset($dayScores['overall'])): ?>
                  <p class="weekly-day-score"><?= $h($t('horoscope.score.overall')) ?> · <?= (int) $dayScores['overall'] ?></p>
                <?php endif; ?>
                <?php if ($dayText !== ''): ?>
                  <p class="weekly-day-text"><?= nl2br($h($dayText)) ?></p>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($lucky !== []): ?>
        <p class="lucky-line">
          <?php
          $bits = [];
          foreach (['number' => 'horoscope.lucky.number', 'color' => 'horoscope.lucky.color', 'time' => 'horoscope.lucky.time'] as $k => $labKey) {
              if (!empty($lucky[$k])) {
                  $bits[] = $t($labKey) . ': ' . (is_array($lucky[$k]) ? implode(', ', $lucky[$k]) : (string) $lucky[$k]);
              }
          }
          echo $h(implode(' · ', $bits));
          ?>
        </p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Dismissible pay popup (not buried in page errors) -->
<div id="horoscope-notice-root" class="astro-notice" <?= !empty($payRequired) ? '' : 'hidden' ?>>
  <div class="astro-notice-backdrop" id="horoscope-notice-backdrop" tabindex="-1"></div>
  <div
    class="astro-notice-dialog"
    id="horoscope-notice-dialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="horoscope-notice-title"
  >
    <button
      type="button"
      class="astro-notice-close"
      id="horoscope-notice-close"
      aria-label="<?= $h($t('chat.notice.close')) ?>"
    >
      <span aria-hidden="true">×</span>
    </button>
    <div class="astro-notice-panel is-pay">
      <h2 class="astro-notice-title" id="horoscope-notice-title"><?= $h($t('horoscope.personal.pack.title')) ?></h2>
      <p class="astro-notice-lead" id="horoscope-notice-lead"><?= $h($t('horoscope.personal.pack.lead')) ?></p>
      <p class="astro-notice-price" id="horoscope-notice-price">
        <?= $h($t('chat.pack.amount', [
            'ars' => (string) ($pack['price_ars'] ?? ''),
            'currency' => (string) ($pack['currency'] ?? 'ARS'),
        ])) ?>
        ·
        <?= $h($t('chat.pack.amount_usd', ['usd' => (string) ($pack['price_usd'] ?? '1.25')])) ?>
      </p>
      <button type="button" class="astro-notice-cta" id="horoscope-notice-pack-cta">
        <?= $h($t('horoscope.personal.pack.cta')) ?>
      </button>
      <p class="astro-notice-hint" id="horoscope-notice-hint">
        <?= $h($t('horoscope.personal.pack.hint', [
            'email' => (string) ($pack['contact_email'] ?? 'astro.logica.uge@gmail.com'),
        ])) ?>
      </p>
    </div>
  </div>
</div>

<script src="/assets/js/horoscope-personal.js" defer></script>
<?php if (!empty($payRequired)): ?>
<script>
  document.body.classList.add('has-astro-notice');
</script>
<?php endif; ?>
