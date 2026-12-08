<?php
/** @var array<string, mixed> $form */
/** @var bool $submitted */
/** @var array<string, mixed>|null $horoscope */
/** @var array<string, mixed>|null $period */
/** @var list<array<string, mixed>> $days */
/** @var \App\Models\DailySky|null $sky */
/** @var string|null $error */
/** @var bool $apiReady */
/** @var callable(string, array=): string $t */
/** @var string $lang */

use App\Support\PlanetMeanings;

$signIds = ['aries','taurus','gemini','cancer','leo','virgo','libra','scorpio','sagittarius','capricorn','aquarius','pisces'];
$selected = strtolower((string) ($form['sign'] ?? 'scorpio'));
$content = is_array($horoscope['content'] ?? null) ? $horoscope['content'] : [];
$scores = is_array($horoscope['scores'] ?? null) ? $horoscope['scores'] : [];
$lucky = is_array($horoscope['lucky'] ?? null) ? $horoscope['lucky'] : [];
$days = is_array($days ?? null) ? $days : [];
$period = is_array($period ?? null) ? $period : (is_array($horoscope['period'] ?? null) ? $horoscope['period'] : null);
$overview = (string) (
    $content['weekly_summary']
    ?? $content['text']
    ?? $content['overview']
    ?? $content['general']
    ?? $content['summary']
    ?? ''
);
$theme = (string) ($content['theme'] ?? ($horoscope['sky']['moon_theme'] ?? ''));
$moonPhase = (string) ($content['moon_phase'] ?? ($horoscope['sky']['moon_phase'] ?? ''));
$keywords = is_array($content['keywords'] ?? null) ? $content['keywords'] : [];
$insights = is_array($content['supporting_insights'] ?? null) ? $content['supporting_insights'] : [];
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$lang = $lang ?? 'es';

$periodLabel = '';
if (is_array($period) && !empty($period['start']) && !empty($period['end'])) {
    $periodLabel = (string) $period['start'] . ' → ' . (string) $period['end'];
}
?>
<section class="feature-page">
  <header class="feature-hero">
    <p class="hoy-date"><?= $h($t('horoscope.eyebrow')) ?></p>
    <h1 class="hoy-title"><?= $h($t('horoscope.title')) ?></h1>
    <p class="hoy-sub"><?= $h($t('horoscope.sub')) ?></p>
  </header>

  <?php if (!$apiReady): ?>
    <p class="feature-banner is-warn"><?= $h($t('api.missing')) ?></p>
  <?php endif; ?>
  <?php if ($error): ?>
    <p class="feature-banner is-error"><?= $h($error) ?></p>
  <?php endif; ?>

  <form class="astro-form horoscope-form" method="post" action="/horoscopo-semanal">
    <h2><?= $h($t('horoscope.pick_sign')) ?></h2>
    <div class="sign-picker" role="listbox" aria-label="<?= $h($t('horoscope.pick_sign')) ?>">
      <?php foreach ($signIds as $id):
        $isOn = $selected === $id;
        ?>
        <label
          class="sign-chip<?= $isOn ? ' is-selected' : '' ?>"
          aria-selected="<?= $isOn ? 'true' : 'false' ?>"
        >
          <input type="radio" name="sign" value="<?= $h($id) ?>" <?= $isOn ? 'checked' : '' ?>>
          <span class="sign-chip-glyph" aria-hidden="true"><?= PlanetMeanings::SIGN_GLYPH[$id] ?? '·' ?></span>
          <span class="sign-chip-label"><?= $h(PlanetMeanings::signName($id, $lang)) ?></span>
        </label>
      <?php endforeach; ?>
    </div>
    <button type="submit" class="astro-submit"><?= $h($t('horoscope.submit')) ?></button>
  </form>

  <?php if (is_array($horoscope)): ?>
    <div class="horoscope-result">
      <div class="horoscope-head">
        <p class="hoy-date"><?= $h($periodLabel !== '' ? strtoupper($periodLabel) : $t('horoscope.week_label')) ?></p>
        <h2><?= $h(PlanetMeanings::signName($selected, $lang)) ?> <?= PlanetMeanings::SIGN_GLYPH[$selected] ?? '' ?></h2>
        <?php if ($theme !== ''): ?>
          <p class="hoy-sub"><?= $h($t('horoscope.theme', ['theme' => $theme])) ?></p>
        <?php endif; ?>
        <?php if ($moonPhase !== ''): ?>
          <p class="hoy-sub"><?= $h($t('horoscope.moon_phase', ['phase' => $moonPhase])) ?></p>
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
